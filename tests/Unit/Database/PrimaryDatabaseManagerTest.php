<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 4 — PrimaryDatabaseManager (Tests)
|--------------------------------------------------------------------------
*/

use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Exceptions\TenantException;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Services\Database\PrimaryDatabaseManager;
use Illuminate\Support\Facades\Crypt;

uses(Tests\TestCase::class);

it('registers the primary database manager as a scoped service', function () {
    expect(app(PrimaryDatabaseManager::class))
        ->toBeInstanceOf(PrimaryDatabaseManager::class)
        ->toBe(app(PrimaryDatabaseManager::class));
});

it('configures the primary connection from an active primary database', function () {
    $tenant = Tenant::factory()->create();

    TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::PRIMARY,
        'driver' => DatabaseDriver::MYSQL,
        'status' => DatabaseStatus::ACTIVE,
        'host' => '10.0.0.5',
        'port' => '3308',
        'database' => 'acme_primary',
        'username' => 'acme',
        'password' => 's3cret',
    ]);

    app(PrimaryDatabaseManager::class)->initialize($tenant);

    $config = config('database.connections.primary');

    expect($config['driver'])->toBe('mysql')
        ->and($config['host'])->toBe('10.0.0.5')
        ->and((string) $config['port'])->toBe('3308')
        ->and($config['database'])->toBe('acme_primary')
        ->and($config['username'])->toBe('acme');

    // The password is passed through as its encrypted-at-rest value.
    expect(Crypt::decryptString($config['password']))->toBe('s3cret');
});

it('fails closed when the tenant has no primary database', function () {
    $tenant = Tenant::factory()->create();

    expect(fn () => app(PrimaryDatabaseManager::class)->initialize($tenant))
        ->toThrow(TenantException::class, 'No active primary database found');
});

it('fails closed when the primary database is not active', function () {
    $tenant = Tenant::factory()->create();

    TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::PRIMARY,
        'driver' => DatabaseDriver::MYSQL,
        'status' => DatabaseStatus::PROVISIONING,
    ]);

    expect(fn () => app(PrimaryDatabaseManager::class)->initialize($tenant))
        ->toThrow(TenantException::class, 'No active primary database found');
});

it('fails closed when the tenant only has operational databases', function () {
    $tenant = Tenant::factory()->create();

    TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::OPERATIONAL,
        'driver' => DatabaseDriver::SQLITE,
        'status' => DatabaseStatus::ACTIVE,
    ]);

    expect(fn () => app(PrimaryDatabaseManager::class)->initialize($tenant))
        ->toThrow(TenantException::class, 'No active primary database found');
});

it('configures the primary connection directly from a database record', function () {
    $tenant = Tenant::factory()->create();

    $db = TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::PRIMARY,
        'driver' => DatabaseDriver::MYSQL,
        'status' => DatabaseStatus::ACTIVE,
        'host' => 'db.internal',
        'port' => '3306',
        'database' => 'tenant_primary',
        'username' => 'root',
    ]);

    app(PrimaryDatabaseManager::class)->configureFrom($db);

    expect(config('database.connections.primary.driver'))->toBe('mysql')
        ->and(config('database.connections.primary.host'))->toBe('db.internal')
        ->and(config('database.connections.primary.database'))->toBe('tenant_primary')
        ->and(config('database.connections.primary.username'))->toBe('root');
});
