<?php

declare(strict_types=1);

use App\Enums\DatabaseType;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantAwareCacheManager;
use App\Services\Tenancy\TenantContext;
use Illuminate\Cache\CacheManager;
use Illuminate\Contracts\Redis\Factory as RedisFactory;

beforeEach(function () {
    config()->set('cache.stores.shared_redis', [
        'driver' => 'redis',
        'connection' => 'cache',
        'lock_connection' => 'locks',
    ]);

    $this->redis = Mockery::mock(RedisFactory::class);
    app()->instance('redis', $this->redis);

    $this->selectScope = function (string $scope): void {
        if ($scope === 'central') {
            return;
        }

        $tenant = Tenant::factory()->create();
        app(TenantContext::class)->setTenant($tenant);

        if ($scope === 'operational') {
            $database = TenantDatabase::factory()->create([
                'tenant_id' => $tenant->id,
                'type' => DatabaseType::OPERATIONAL,
            ]);
            app(OperationalDatabaseContext::class)->setOperationalDatabase($database);
        }
    };
});

it('rejects Redis bulk flushing without contacting the backend', function (string $scope, bool $defaultStore) {
    ($this->selectScope)($scope);
    $this->redis->shouldNotReceive('connection');

    if ($defaultStore) {
        config()->set('cache.default', 'shared_redis');
    }

    expect(fn () => app(TenantAwareCacheManager::class)->flush($defaultStore ? null : 'shared_redis'))
        ->toThrow(LogicException::class, 'Scoped cache flushing is not supported for [redis].');
})->with(['central', 'tenant', 'operational'])->with([
    'named store' => [false],
    'default store' => [true],
]);

it('still supports deleting individual Redis keys within the current scope', function (string $scope) {
    ($this->selectScope)($scope);
    $manager = app(TenantAwareCacheManager::class);
    $connection = Mockery::mock();
    $connection->shouldReceive('del')->once()->with($manager->prefix().'stock')->andReturn(1);
    $connection->shouldNotReceive('flushdb');
    $connection->shouldNotReceive('flushall');
    $this->redis->shouldReceive('connection')->once()->with('cache')->andReturn($connection);

    expect($manager->forget('stock', 'shared_redis'))->toBeTrue();
})->with(['central', 'tenant', 'operational']);

it('rejects other backends without a guaranteed scoped flush before resolving them', function (string $driver) {
    config()->set('cache.stores.shared_backend', ['driver' => $driver]);
    $cache = Mockery::mock(CacheManager::class);
    $cache->shouldNotReceive('store');
    $cache->shouldNotReceive('forgetDriver');
    $manager = new TenantAwareCacheManager(
        config(), $cache, app(TenantContext::class), app(OperationalDatabaseContext::class),
    );

    expect(fn () => $manager->flush('shared_backend'))
        ->toThrow(LogicException::class, 'Scoped cache flushing is not supported for ['.$driver.'].');
})->with(['memcached', 'dynamodb', 'octane', 'failover']);
