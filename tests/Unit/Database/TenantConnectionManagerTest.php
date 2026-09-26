<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| TenantConnectionManager — the lifecycle of the dynamic tenancy connections
|--------------------------------------------------------------------------
*/

use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Exceptions\TenantException;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Services\Database\TenantConnectionManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(Tests\TestCase::class);

afterEach(function () {
    File::deleteDirectory(storage_path('framework/testing/tenants'));
});

/**
 * Create an active operational SQLite data source backed by a real file.
 *
 * The path is built from ULIDs only, exactly like the production file manager.
 */
function sqlite_data_source(Tenant $tenant, array $overrides = []): TenantDatabase
{
    $database = TenantDatabase::factory()->create(array_merge([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::OPERATIONAL,
        'driver' => DatabaseDriver::SQLITE,
        'status' => DatabaseStatus::ACTIVE,
    ], $overrides));

    $directory = storage_path('framework/testing/tenants/'.$tenant->id);
    File::ensureDirectoryExists($directory);

    $path = $directory.'/'.$database->id.'.sqlite';
    File::put($path, '');

    $database->update(['path' => $path]);

    return $database->refresh();
}

it('is registered as a request-scoped service', function () {
    expect(app(TenantConnectionManager::class))
        ->toBeInstanceOf(TenantConnectionManager::class)
        ->toBe(app(TenantConnectionManager::class));
});

it('binds the operational connection for an active sqlite data source', function () {
    $tenant = Tenant::factory()->create();
    $database = sqlite_data_source($tenant);

    app(TenantConnectionManager::class)->initialize($database);

    $config = config('database.connections.operational');

    expect($config['driver'])->toBe('sqlite')
        ->and($config['database'])->toBe($database->path)
        ->and($config['journal_mode'])->toBe('WAL');
});

it('binds the primary connection for an active primary database', function () {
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

    app(TenantConnectionManager::class)->initializeTenant($tenant);

    $config = config('database.connections.primary');

    expect($config['driver'])->toBe('mysql')
        ->and($config['host'])->toBe('10.0.0.5')
        ->and($config['database'])->toBe('acme_primary')
        ->and(Crypt::decryptString($config['password']))->toBe('s3cret');
});

it('applies sqlite pragmas and yields a fully usable connection', function () {
    $tenant = Tenant::factory()->create();
    $database = sqlite_data_source($tenant);

    app(TenantConnectionManager::class)->initialize($database);

    $connection = DB::connection('operational');

    expect(mb_strtolower((string) $connection->selectOne('PRAGMA journal_mode')->journal_mode))->toBe('wal')
        ->and((int) $connection->selectOne('PRAGMA busy_timeout')->timeout)->toBe(5000)
        ->and((int) $connection->selectOne('PRAGMA foreign_keys')->foreign_keys)->toBe(1);

    // The connection must support real schema + DML work.
    Schema::connection('operational')->create('widgets', function (Blueprint $table) {
        $table->ulid('id')->primary();
        $table->string('name');
        $table->timestamps();
    });

    $connection->table('widgets')->insert([
        'id' => (string) Str::ulid(),
        'name' => 'gear',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect($connection->table('widgets')->count())->toBe(1);
});

it('binds the operational connection for a mysql data source', function () {
    $tenant = Tenant::factory()->create();

    $database = TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::OPERATIONAL,
        'driver' => DatabaseDriver::MYSQL,
        'status' => DatabaseStatus::ACTIVE,
        'host' => '10.0.0.9',
        'port' => '3310',
        'database' => 'acme_ops',
        'username' => 'ops',
        'password' => 'op-secret',
    ]);

    app(TenantConnectionManager::class)->initialize($database);

    $config = config('database.connections.operational');

    expect($config['driver'])->toBe('mysql')
        ->and($config['host'])->toBe('10.0.0.9')
        ->and((string) $config['port'])->toBe('3310')
        ->and($config['database'])->toBe('acme_ops')
        ->and($config['username'])->toBe('ops');
});

it('refuses to bind a connection to an inactive database', function () {
    $tenant = Tenant::factory()->create();

    $database = TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::OPERATIONAL,
        'driver' => DatabaseDriver::SQLITE,
        'status' => DatabaseStatus::PROVISIONING,
    ]);

    expect(fn () => app(TenantConnectionManager::class)->initialize($database))
        ->toThrow(TenantException::class, 'is not active');
});

it('fails closed when the tenant has no active primary database', function () {
    $tenant = Tenant::factory()->create();

    expect(fn () => app(TenantConnectionManager::class)->initializeTenant($tenant))
        ->toThrow(TenantException::class, 'No active primary database found');
});

it('fails closed when the primary database is still provisioning', function () {
    $tenant = Tenant::factory()->create();

    TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::PRIMARY,
        'driver' => DatabaseDriver::SQLITE,
        'status' => DatabaseStatus::PROVISIONING,
    ]);

    expect(fn () => app(TenantConnectionManager::class)->initializeTenant($tenant))
        ->toThrow(TenantException::class, 'No active primary database found');
});

it('fails closed when the tenant only has operational databases', function () {
    $tenant = Tenant::factory()->create();
    sqlite_data_source($tenant);

    expect(fn () => app(TenantConnectionManager::class)->initializeTenant($tenant))
        ->toThrow(TenantException::class, 'No active primary database found');
});

it('binds a connection to a database that is still provisioning', function () {
    $tenant = Tenant::factory()->create();

    // A database cannot be `active` before its own schema exists, so the
    // provisioning path must be able to bypass the active check.
    $database = sqlite_data_source($tenant, ['status' => DatabaseStatus::PROVISIONING]);

    app(TenantConnectionManager::class)->configure($database);

    expect(config('database.connections.operational.database'))->toBe($database->path);
});

it('forgets a connection that was never opened', function () {
    // Must be a safe no-op, not an error: teardown may run for a database
    // whose connection was never established.
    expect(fn () => app(TenantConnectionManager::class)->forget(DatabaseType::PRIMARY))
        ->not->toThrow(TenantException::class);
});

it('refreshes the recorded size of a sqlite data source from its file', function () {
    $tenant = Tenant::factory()->create();
    $database = sqlite_data_source($tenant);

    File::put($database->path, str_repeat('a', 2048));

    app(TenantConnectionManager::class)->refreshSize($database);

    expect($database->fresh()->size_bytes)->toBe(2048);
});

it('records a zero size when the sqlite file does not exist', function () {
    $tenant = Tenant::factory()->create();
    $database = sqlite_data_source($tenant);

    File::delete($database->path);

    app(TenantConnectionManager::class)->refreshSize($database);

    expect($database->fresh()->size_bytes)->toBe(0);
});
