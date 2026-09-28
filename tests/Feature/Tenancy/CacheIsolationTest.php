<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 12 — Tenant-aware cache isolation (Step 12.1, 12.2 / Spec §36, §29)
|--------------------------------------------------------------------------
*/

use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantAwareCacheManager;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    // The harness only migrates the central/primary tenancy schema, so the
    // framework's own `cache` / `cache_locks` tables are created here on the
    // central connection. That lets the `database` store — the production
    // default — be exercised for real instead of on the prefix-less `array`
    // store the test-suite defaults to.
    Artisan::call('migrate', [
        '--database' => 'central',
        '--path' => ['database/migrations'],
        '--force' => true,
    ]);

    config()->set('cache.stores.scoped', [
        'driver' => 'database',
        'connection' => 'central',
        'table' => 'cache',
        'lock_connection' => 'central',
        'lock_table' => 'cache_locks',
    ]);

    $this->store = 'scoped';
    $this->manager = app(TenantAwareCacheManager::class);
});

it('uses the central prefix when no tenant is resolved', function () {
    expect($this->manager->prefix())->toBe('central:')
        ->and($this->manager->apply($this->store))->toBe('central:')
        ->and(config('cache.stores.'.$this->store.'.prefix'))->toBe('central:');
});

it('scopes the prefix to the tenant and then to the operational database', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $germany = create_operational_database($acme, ['name' => 'germany']);

    app(TenantContext::class)->setTenant($acme);
    expect($this->manager->prefix())->toBe('tenant:'.$acme->id.':');

    app(OperationalDatabaseContext::class)->setOperationalDatabase($germany);
    expect($this->manager->prefix())->toBe('tenant:'.$acme->id.':ds:'.$germany->id.':');

    // Idempotent re-scope through the same manager instance.
    expect($this->manager->apply($this->store))->toBe('tenant:'.$acme->id.':ds:'.$germany->id.':');
});

it('keeps two tenants apart in one shared cache store', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $globex = create_tenant_with_domain('globex.localhost');

    app(TenantContext::class)->setTenant($acme);
    $this->manager->apply($this->store);
    Cache::store($this->store)->put('settings', 'acme-value', 60);

    app(TenantContext::class)->setTenant($globex);
    $this->manager->apply($this->store);
    expect(Cache::store($this->store)->get('settings'))->toBeNull();

    Cache::store($this->store)->put('settings', 'globex-value', 60);
    expect(Cache::store($this->store)->get('settings'))->toBe('globex-value');

    // ACME's entry is untouched under its own prefix.
    app(TenantContext::class)->setTenant($acme);
    $this->manager->apply($this->store);
    expect(Cache::store($this->store)->get('settings'))->toBe('acme-value');

    $keys = DB::connection('central')->table('cache')->pluck('key')->all();

    expect($keys)->toHaveCount(2);

    foreach ($keys as $key) {
        expect($key)->toStartWith('tenant:');
    }
});

it('never lets a tenant read the central namespace', function () {
    $acme = create_tenant_with_domain('acme.localhost');

    $this->manager->apply($this->store);
    Cache::store($this->store)->put('shared', 'central-value', 60);

    app(TenantContext::class)->setTenant($acme);
    $this->manager->apply($this->store);

    expect(Cache::store($this->store)->get('shared'))->toBeNull()
        ->and(DB::connection('central')->table('cache')->where('key', 'central:shared')->exists())->toBeTrue();
});

it('never lets the central namespace read a tenant entry', function () {
    $acme = create_tenant_with_domain('acme.localhost');

    app(TenantContext::class)->setTenant($acme);
    $this->manager->apply($this->store);
    Cache::store($this->store)->put('shared', 'acme-value', 60);

    app(TenantContext::class)->clear();
    $this->manager->apply($this->store);

    expect(Cache::store($this->store)->get('shared'))->toBeNull();
});

it('isolates operational database scoped keys inside one tenant', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $germany = create_operational_database($acme, ['name' => 'germany']);
    $france = create_operational_database($acme, ['name' => 'france', 'is_default' => false]);

    app(TenantContext::class)->setTenant($acme);

    app(OperationalDatabaseContext::class)->setOperationalDatabase($germany);
    $this->manager->apply($this->store);
    Cache::store($this->store)->put('stock', 'germany-stock', 60);

    app(OperationalDatabaseContext::class)->setOperationalDatabase($france);
    $this->manager->apply($this->store);
    expect(Cache::store($this->store)->get('stock'))->toBeNull();

    app(OperationalDatabaseContext::class)->setOperationalDatabase($germany);
    $this->manager->apply($this->store);
    expect(Cache::store($this->store)->get('stock'))->toBe('germany-stock');
});

it('flushes only the current tenant scope', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $globex = create_tenant_with_domain('globex.localhost');

    app(TenantContext::class)->setTenant($acme);
    $this->manager->apply($this->store);
    Cache::store($this->store)->put('a', 'acme', 60);

    app(TenantContext::class)->setTenant($globex);
    $this->manager->apply($this->store);
    Cache::store($this->store)->put('b', 'globex', 60);

    app(TenantContext::class)->setTenant($acme);
    $this->manager->flush($this->store);

    expect(Cache::store($this->store)->get('a'))->toBeNull();

    app(TenantContext::class)->setTenant($globex);
    $this->manager->apply($this->store);

    expect(Cache::store($this->store)->get('b'))->toBe('globex');
});

it('re-scopes the cache prefix through the middleware', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    Route::middleware(['web', 'tenant-host', 'tenant-identify', 'scoped-cache'])
        ->get('/_cache-scope', fn () => response()->json([
            'prefix' => config('cache.stores.'.config('cache.default').'.prefix'),
        ]));

    $this->get('http://acme.localhost/_cache-scope')
        ->assertOk()
        ->assertJsonPath('prefix', 'tenant:'.$acme->id.':');
});

it('pins the central prefix on the central host', function () {
    Route::middleware(['web', 'central-host', 'scoped-cache'])
        ->get('/_central-scope', fn () => response()->json([
            'prefix' => config('cache.stores.'.config('cache.default').'.prefix'),
        ]));

    $this->get('http://'.central_host().'/_central-scope')
        ->assertOk()
        ->assertJsonPath('prefix', 'central:');
});
