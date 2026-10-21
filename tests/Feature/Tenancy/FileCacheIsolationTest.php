<?php

declare(strict_types=1);

use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantAwareCacheManager;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    // The harness removes this process's tenant storage root after each test.
    $this->cacheRoot = $this->tenantStorageRoot().'/cache/data';
    $this->lockRoot = $this->tenantStorageRoot().'/cache/locks';
    $this->store = 'scoped_file';
    config()->set('cache.stores.'.$this->store, [
        'driver' => 'file',
        'path' => $this->cacheRoot,
        'lock_path' => $this->lockRoot,
    ]);

    $acme = create_tenant_with_domain('acme.localhost');
    $globex = create_tenant_with_domain('globex.localhost');
    $germany = create_operational_database($acme, ['name' => 'Germany']);
    $france = create_operational_database($acme, ['name' => 'France', 'is_default' => false]);
    $this->scopes = [
        'central' => [null, null],
        'acme' => [$acme, null],
        'germany' => [$acme, $germany],
        'france' => [$acme, $france],
        'globex' => [$globex, null],
    ];

    $this->selectScope = function (string $name): void {
        [$tenant, $database] = $this->scopes[$name];
        app(TenantContext::class)->clear();
        app(OperationalDatabaseContext::class)->clear();

        if ($tenant !== null) {
            app(TenantContext::class)->setTenant($tenant);
        }

        if ($database !== null) {
            app(OperationalDatabaseContext::class)->setOperationalDatabase($database);
        }

        app(TenantAwareCacheManager::class)->apply($this->store);
    };
});

it('isolates identical file cache keys across central, tenant and operational scopes', function () {
    // Old, unscoped cache entries must not be exposed after enabling isolation.
    Cache::store($this->store)->put('settings', 'legacy shared value', 60);

    foreach (array_keys($this->scopes) as $name) {
        ($this->selectScope)($name);
        expect(Cache::store($this->store)->get('settings'))->toBeNull();
        Cache::store($this->store)->put('settings', $name, 60);
    }

    foreach (array_keys($this->scopes) as $name) {
        ($this->selectScope)($name);
        expect(Cache::store($this->store)->get('settings'))->toBe($name);
    }
});

it('flushes only the selected file cache scope', function (string $target) {
    foreach (array_keys($this->scopes) as $name) {
        ($this->selectScope)($name);
        Cache::store($this->store)->put('settings', $name, 60);
    }

    ($this->selectScope)($target);
    app(TenantAwareCacheManager::class)->flush($this->store);

    foreach (array_keys($this->scopes) as $name) {
        ($this->selectScope)($name);
        expect(Cache::store($this->store)->get('settings'))->toBe($name === $target ? null : $name);
    }
})->with(['central', 'acme', 'germany', 'france', 'globex']);

it('forgets a file cache entry without removing another scopes entry', function () {
    foreach (['acme', 'globex'] as $name) {
        ($this->selectScope)($name);
        Cache::store($this->store)->put('settings', $name, 60);
    }

    ($this->selectScope)('acme');
    expect(app(TenantAwareCacheManager::class)->forget('settings', $this->store))->toBeTrue()
        ->and(Cache::store($this->store)->get('settings'))->toBeNull();

    ($this->selectScope)('globex');
    expect(Cache::store($this->store)->get('settings'))->toBe('globex');
});

it('isolates file locks across scopes', function (bool $separateLockDirectory) {
    if (! $separateLockDirectory) {
        config()->set('cache.stores.'.$this->store.'.lock_path', null);
    }

    $locks = [];

    try {
        foreach (array_keys($this->scopes) as $name) {
            ($this->selectScope)($name);
            $locks[$name] = Cache::store($this->store)->lock('billing', 60);
            expect($locks[$name]->get())->toBeTrue();
        }

        foreach (array_keys($this->scopes) as $name) {
            ($this->selectScope)($name);
            expect(Cache::store($this->store)->lock('billing', 60)->get())->toBeFalse();
        }
    } finally {
        foreach ($locks as $lock) {
            $lock->release();
        }
    }
})->with(['separate lock directory' => [true], 'default data directory' => [false]]);

it('keeps file cache paths stable when the scoped manager is recreated', function () {
    ($this->selectScope)('germany');
    $path = config('cache.stores.'.$this->store.'.path');
    $lockPath = config('cache.stores.'.$this->store.'.lock_path');
    Cache::store($this->store)->put('settings', 'retained', 60);

    // Simulate a new request-scoped service in a long-lived application.
    app()->forgetInstance(TenantAwareCacheManager::class);
    app(TenantAwareCacheManager::class)->apply($this->store);

    expect(config('cache.stores.'.$this->store.'.path'))->toBe($path)
        ->and(config('cache.stores.'.$this->store.'.lock_path'))->toBe($lockPath)
        ->and(Cache::store($this->store)->get('settings'))->toBe('retained');

    ($this->selectScope)('central');
    ($this->selectScope)('germany');

    expect(config('cache.stores.'.$this->store.'.path'))->toBe($path)
        ->and(Cache::store($this->store)->get('settings'))->toBe('retained');
});

it('isolates file caching through request middleware and resets to the central scope', function () {
    config()->set('cache.default', $this->store);

    Route::middleware(['clear-tenancy-context', 'web', 'tenant-host', 'tenant-identify', 'scoped-cache'])
        ->get('/_file-cache', function () {
            $previous = Cache::get('settings');
            Cache::put('settings', tenant()->id, 60);

            return response()->json(['previous' => $previous, 'tenant' => tenant()->id]);
        });

    $acme = $this->scopes['acme'][0];
    $globex = $this->scopes['globex'][0];

    $this->get('http://acme.localhost/_file-cache')
        ->assertOk()->assertJson(['previous' => null, 'tenant' => $acme->id]);
    $centralPath = config('cache.stores.'.$this->store.'.path');
    expect(tenant())->toBeNull()
        ->and(Cache::get('settings'))->toBeNull();

    $this->get('http://globex.localhost/_file-cache')
        ->assertOk()->assertJson(['previous' => null, 'tenant' => $globex->id]);
    $this->get('http://acme.localhost/_file-cache')
        ->assertOk()->assertJson(['previous' => $acme->id, 'tenant' => $acme->id]);

    expect(config('cache.stores.'.$this->store.'.path'))->toBe($centralPath)
        ->and(Cache::get('settings'))->toBeNull();
});
