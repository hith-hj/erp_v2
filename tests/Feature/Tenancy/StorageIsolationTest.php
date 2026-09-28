<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 12 — Tenant-aware storage isolation (Steps 12.5, 12.6 / Spec §36, §29)
|--------------------------------------------------------------------------
*/

use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantAwareStorageManager;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->storage = app(TenantAwareStorageManager::class);
});

it('uses the canonical roots while no tenant is resolved', function () {
    expect($this->storage->root('local'))->toBe(storage_path('app/private'))
        ->and($this->storage->root('public'))->toBe(storage_path('app/public'));
});

it('roots the scoped disks under the tenant directory', function () {
    $acme = create_tenant_with_domain('acme.localhost');

    app(TenantContext::class)->setTenant($acme);
    $this->storage->apply();

    $tenantRoot = tenants_storage_path((string) $acme->id);

    expect($this->storage->root('local'))->toBe($tenantRoot.DIRECTORY_SEPARATOR.'private')
        ->and($this->storage->root('public'))->toBe($tenantRoot.DIRECTORY_SEPARATOR.'public');
});

it('appends the operational database segment once a operational database is selected', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $germany = create_operational_database($acme, ['name' => 'germany']);

    app(TenantContext::class)->setTenant($acme);
    $this->storage->apply();

    app(OperationalDatabaseContext::class)->setOperationalDatabase($germany);
    $this->storage->apply();

    $scoped = tenants_storage_path((string) $acme->id, 'databases', (string) $germany->id);

    expect($this->storage->root('local'))->toBe($scoped.DIRECTORY_SEPARATOR.'private')
        ->and($this->storage->root('public'))->toBe($scoped.DIRECTORY_SEPARATOR.'public');
});

it('writes tenant files under the tenant root and keeps them apart', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $globex = create_tenant_with_domain('globex.localhost');

    app(TenantContext::class)->setTenant($acme);
    $this->storage->apply();
    Storage::disk('local')->put('note.txt', 'acme');
    Storage::disk('public')->put('logo.txt', 'acme-public');

    app(TenantContext::class)->setTenant($globex);
    $this->storage->apply();

    expect(Storage::disk('local')->exists('note.txt'))->toBeFalse();

    Storage::disk('local')->put('note.txt', 'globex');

    app(TenantContext::class)->setTenant($acme);
    $this->storage->apply();

    expect(Storage::disk('local')->get('note.txt'))->toBe('acme')
        ->and(Storage::disk('public')->get('logo.txt'))->toBe('acme-public');

    expect(file_exists(tenants_storage_path((string) $acme->id, 'private', 'note.txt')))->toBeTrue()
        ->and(file_exists(tenants_storage_path((string) $globex->id, 'private', 'note.txt')))->toBeTrue()
        ->and(file_exists(tenants_storage_path((string) $acme->id, 'public', 'logo.txt')))->toBeTrue();
});

it('scopes files to the operational database when one is selected', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $germany = create_operational_database($acme, ['name' => 'germany']);

    app(TenantContext::class)->setTenant($acme);
    app(OperationalDatabaseContext::class)->setOperationalDatabase($germany);
    $this->storage->apply();

    Storage::disk('local')->put('stock.txt', 'germany');

    expect(file_exists(tenants_storage_path(
        (string) $acme->id,
        'databases',
        (string) $germany->id,
        'private',
        'stock.txt',
    )))->toBeTrue();
});

it('restores the canonical roots when the context is cleared', function () {
    $acme = create_tenant_with_domain('acme.localhost');

    app(TenantContext::class)->setTenant($acme);
    $this->storage->apply();

    app(TenantContext::class)->clear();
    app(OperationalDatabaseContext::class)->clear();
    $this->storage->apply();

    expect($this->storage->root('local'))->toBe(storage_path('app/private'))
        ->and($this->storage->root('public'))->toBe(storage_path('app/public'));
});

it('scopes storage roots through the middleware', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    Route::middleware(['web', 'tenant-host', 'tenant-identify', 'scoped-storage'])
        ->get('/_storage-scope', fn () => response()->json([
            'local' => config('filesystems.disks.local.root'),
        ]));

    $this->get('http://acme.localhost/_storage-scope')
        ->assertOk()
        ->assertJsonPath('local', tenants_storage_path((string) $acme->id, 'private'));
});
