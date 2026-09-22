<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 4 — OperationalDatabaseManager (Tests)
|--------------------------------------------------------------------------
*/

use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Exceptions\PlanLimitExceededException;
use App\Exceptions\TenantException;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Services\Database\OperationalDatabaseManager;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(Tests\TestCase::class);

afterEach(function () {
    File::deleteDirectory(storage_path('framework/testing/tenants'));
});

/**
 * Create an active operational SQLite data-source backed by a real file.
 * The path is built from ULIDs only (Spec §11 / Step 4.2).
 */
if (! function_exists('operational_sqlite_data_source')) {
    function operational_sqlite_data_source(Tenant $tenant, array $overrides = []): TenantDatabase
    {
        $db = TenantDatabase::factory()->create(array_merge([
            'tenant_id' => $tenant->id,
            'type' => DatabaseType::OPERATIONAL,
            'driver' => DatabaseDriver::SQLITE,
            'status' => DatabaseStatus::ACTIVE,
        ], $overrides));

        $directory = storage_path('framework/testing/tenants/'.$tenant->id);
        File::ensureDirectoryExists($directory);

        $path = $directory.'/'.$db->id.'.sqlite';
        File::put($path, '');

        $db->update(['path' => $path]);

        return $db->refresh();
    }
}

it('registers the operational database manager as a scoped service', function () {
    expect(app(OperationalDatabaseManager::class))
        ->toBeInstanceOf(OperationalDatabaseManager::class)
        ->toBe(app(OperationalDatabaseManager::class));
});

it('configures the operational connection for an active sqlite data source', function () {
    $tenant = Tenant::factory()->create();
    $db = operational_sqlite_data_source($tenant);

    app(OperationalDatabaseManager::class)->initialize($db);

    $config = config('database.connections.operational');

    expect($config['driver'])->toBe('sqlite')
        ->and($config['database'])->toBe($db->path)
        ->and($config['foreign_key_constraints'])->toBeTrue()
        ->and($config['busy_timeout'])->toBe(5000)
        ->and($config['journal_mode'])->toBe('WAL');
});

it('applies sqlite pragmas and yields a usable connection', function () {
    $tenant = Tenant::factory()->create();
    $db = operational_sqlite_data_source($tenant);

    app(OperationalDatabaseManager::class)->initialize($db);

    $connection = DB::connection('operational');

    expect(mb_strtolower((string) $connection->selectOne('PRAGMA journal_mode')->journal_mode))->toBe('wal')
        ->and((int) $connection->selectOne('PRAGMA busy_timeout')->timeout)->toBe(5000)
        ->and((int) $connection->selectOne('PRAGMA foreign_keys')->foreign_keys)->toBe(1);

    // The connection must be fully usable for schema + DML work.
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

it('configures the operational connection for a mysql data source', function () {
    $tenant = Tenant::factory()->create();

    $db = TenantDatabase::factory()->create([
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

    app(OperationalDatabaseManager::class)->initialize($db);

    $config = config('database.connections.operational');

    expect($config['driver'])->toBe('mysql')
        ->and($config['host'])->toBe('10.0.0.9')
        ->and((string) $config['port'])->toBe('3310')
        ->and($config['database'])->toBe('acme_ops')
        ->and($config['username'])->toBe('ops');
});

it('rejects a data source that is not operational', function () {
    $tenant = Tenant::factory()->create();

    $primary = TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::PRIMARY,
        'driver' => DatabaseDriver::MYSQL,
        'status' => DatabaseStatus::ACTIVE,
    ]);

    expect(fn () => app(OperationalDatabaseManager::class)->initialize($primary))
        ->toThrow(TenantException::class, 'Expected an operational database');
});

it('rejects an inactive data source', function () {
    $tenant = Tenant::factory()->create();

    $db = TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::OPERATIONAL,
        'driver' => DatabaseDriver::SQLITE,
        'status' => DatabaseStatus::PROVISIONING,
    ]);

    expect(fn () => app(OperationalDatabaseManager::class)->initialize($db))
        ->toThrow(TenantException::class, 'is not active');
});

it('allows a new operational database while within plan limits', function () {
    $plan = Plan::factory()->create([
        'max_operational_databases' => 2,
        'max_total_database_size_mb' => 100,
    ]);
    $tenant = Tenant::factory()->create(['plan' => $plan->id]);

    TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::OPERATIONAL,
        'status' => DatabaseStatus::ACTIVE,
        'size_bytes' => 5 * 1_048_576,
    ]);

    expect(fn () => app(OperationalDatabaseManager::class)->checkPlanLimits($tenant))
        ->not->toThrow(PlanLimitExceededException::class);
});

it('blocks a new operational database when the plan count limit is reached', function () {
    $plan = Plan::factory()->create([
        'max_operational_databases' => 1,
        'max_total_database_size_mb' => 1000,
    ]);
    $tenant = Tenant::factory()->create(['plan' => $plan->id]);

    TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::OPERATIONAL,
        'status' => DatabaseStatus::ACTIVE,
        'size_bytes' => 0,
    ]);

    expect(fn () => app(OperationalDatabaseManager::class)->checkPlanLimits($tenant))
        ->toThrow(PlanLimitExceededException::class, 'maximum 1 operational databases');
});

it('does not count non-active databases toward the plan count limit', function () {
    $plan = Plan::factory()->create([
        'max_operational_databases' => 2,
        'max_total_database_size_mb' => 1000,
    ]);
    $tenant = Tenant::factory()->create(['plan' => $plan->id]);

    TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::OPERATIONAL,
        'status' => DatabaseStatus::ACTIVE,
        'size_bytes' => 0,
    ]);

    TenantDatabase::factory()->count(3)->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::OPERATIONAL,
        'status' => DatabaseStatus::PROVISIONING,
        'size_bytes' => 0,
    ]);

    expect(fn () => app(OperationalDatabaseManager::class)->checkPlanLimits($tenant))
        ->not->toThrow(PlanLimitExceededException::class);
});

it('blocks when the total operational database size exceeds the plan', function () {
    $plan = Plan::factory()->create([
        'max_operational_databases' => 10,
        'max_total_database_size_mb' => 10,
    ]);
    $tenant = Tenant::factory()->create(['plan' => $plan->id]);

    TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::OPERATIONAL,
        'status' => DatabaseStatus::ACTIVE,
        'size_bytes' => 11 * 1_048_576,
    ]);

    expect(fn () => app(OperationalDatabaseManager::class)->checkPlanLimits($tenant))
        ->toThrow(PlanLimitExceededException::class, 'exceeds the maximum of 10 MB');
});

it('accounts for the projected size of the database being created', function () {
    $plan = Plan::factory()->create([
        'max_operational_databases' => 10,
        'max_total_database_size_mb' => 10,
    ]);
    $tenant = Tenant::factory()->create(['plan' => $plan->id]);

    TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::OPERATIONAL,
        'status' => DatabaseStatus::ACTIVE,
        'size_bytes' => 5 * 1_048_576,
    ]);

    $manager = app(OperationalDatabaseManager::class);

    expect(fn () => $manager->checkPlanLimits($tenant, 4.0))
        ->not->toThrow(PlanLimitExceededException::class);

    expect(fn () => $manager->checkPlanLimits($tenant, 6.0))
        ->toThrow(PlanLimitExceededException::class);
});

it('refreshes the recorded size of a sqlite data source from its file', function () {
    $tenant = Tenant::factory()->create();
    $db = operational_sqlite_data_source($tenant);

    File::put($db->path, str_repeat('a', 2048));

    app(OperationalDatabaseManager::class)->refreshSize($db);

    expect($db->fresh()->size_bytes)->toBe(2048);
});

it('records a zero size when the sqlite file does not exist', function () {
    $tenant = Tenant::factory()->create();
    $db = operational_sqlite_data_source($tenant);

    File::delete($db->path);

    app(OperationalDatabaseManager::class)->refreshSize($db);

    expect($db->fresh()->size_bytes)->toBe(0);
});

it('fails closed when the tenant has no plan assigned', function () {
    $tenant = Tenant::factory()->create(['plan' => null]);

    expect(fn () => app(OperationalDatabaseManager::class)->checkPlanLimits($tenant))
        ->toThrow(TenantException::class, 'No plan assigned');
});
