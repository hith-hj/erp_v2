<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| DatabaseMigrator — turning a registry row into a working schema
|--------------------------------------------------------------------------
*/

use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Models\Operational\Material;
use App\Services\Database\DatabaseMigrator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class);

afterEach(function () {
    File::deleteDirectory(storage_path('framework/testing/tenants'));
});

it('migrates the primary schema and seeds it on request', function () {
    $tenant = Tenant::factory()->create();
    $database = create_tenant_sqlite_database($tenant, DatabaseType::PRIMARY, [
        'status' => DatabaseStatus::PROVISIONING,
    ]);

    app(DatabaseMigrator::class)->migrate($database, seed: true);

    expect(Schema::connection('primary')->hasTable('users'))->toBeTrue()
        ->and(Schema::connection('primary')->hasTable('roles'))->toBeTrue();

    // The primary seeder installs the tenant settings.
    expect(DB::connection('primary')->table('tenant_settings')->count())->toBeGreaterThan(0);
});

it('migrates the operational schema and seeds it on request', function () {
    $tenant = Tenant::factory()->create();
    $database = create_tenant_sqlite_database($tenant, DatabaseType::OPERATIONAL, [
        'status' => DatabaseStatus::PROVISIONING,
    ]);

    app(DatabaseMigrator::class)->migrate($database, seed: true);

    expect(Schema::connection('operational')->hasTable('materials'))->toBeTrue()
        ->and(Material::query()->count())->toBe(3);
});

it('migrates without seeding when seeding is not requested', function () {
    $tenant = Tenant::factory()->create();
    $database = create_tenant_sqlite_database($tenant, DatabaseType::OPERATIONAL, [
        'status' => DatabaseStatus::PROVISIONING,
    ]);

    app(DatabaseMigrator::class)->migrate($database);

    expect(Schema::connection('operational')->hasTable('materials'))->toBeTrue()
        ->and(Material::query()->count())->toBe(0);
});

it('binds the connection itself, so callers need no setup', function () {
    $tenant = Tenant::factory()->create();
    $database = create_tenant_sqlite_database($tenant, DatabaseType::OPERATIONAL, [
        'status' => DatabaseStatus::PROVISIONING,
    ]);

    // Deliberately no manual configure() call before migrating.
    app(DatabaseMigrator::class)->migrate($database);

    expect(config('database.connections.operational.database'))->toBe($database->path)
        ->and(Schema::connection('operational')->hasTable('materials'))->toBeTrue();
});

it('assigns the file path when a sqlite database has none yet', function () {
    $tenant = Tenant::factory()->create();

    $database = TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'name' => 'no-path',
        'type' => DatabaseType::OPERATIONAL,
        'driver' => DatabaseDriver::SQLITE,
        'status' => DatabaseStatus::PROVISIONING,
        'path' => null,
    ]);

    app(DatabaseMigrator::class)->migrate($database);

    $path = $database->fresh()->path;

    expect($path)->not->toBeNull()
        ->and(file_exists($path))->toBeTrue()
        ->and(Schema::connection('operational')->hasTable('materials'))->toBeTrue();
});

it('drops and rebuilds the schema on refresh', function () {
    $tenant = Tenant::factory()->create();
    $database = create_tenant_sqlite_database($tenant, DatabaseType::OPERATIONAL, [
        'status' => DatabaseStatus::ACTIVE,
    ]);

    app(DatabaseMigrator::class)->migrate($database, seed: true);
    expect(Material::query()->count())->toBe(3);

    app(DatabaseMigrator::class)->refresh($database, seed: true);

    // Still migrated and seeded — but rebuilt from scratch.
    expect(Schema::connection('operational')->hasTable('materials'))->toBeTrue()
        ->and(Material::query()->count())->toBe(3);
});
