<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| TenantConnectionFactory — the single mapping of type/driver to runtime
|--------------------------------------------------------------------------
*/

use App\Enums\DatabaseDriver;
use App\Enums\DatabaseType;
use App\Exceptions\TenantException;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Services\Database\TenantConnectionFactory;
use Illuminate\Support\Facades\Crypt;

uses(Tests\TestCase::class);

it('maps each database type to its own connection and migration path', function () {
    $factory = app(TenantConnectionFactory::class);

    expect($factory->connectionFor(DatabaseType::PRIMARY))->toBe('primary')
        ->and($factory->connectionFor(DatabaseType::OPERATIONAL))->toBe('operational')
        ->and($factory->migrationPathFor(DatabaseType::PRIMARY))
        ->toBe(config('tenancy.migration_paths.primary'))
        ->and($factory->migrationPathFor(DatabaseType::OPERATIONAL))
        ->toBe(config('tenancy.migration_paths.operational'));
});

it('gives each database type its own seeders', function () {
    $factory = app(TenantConnectionFactory::class);

    expect($factory->seedersFor(DatabaseType::PRIMARY))->toBe([
        Database\Seeders\Primary\RbacSeeder::class,
        Database\Seeders\Primary\TenantSettingsSeeder::class,
    ])->and($factory->seedersFor(DatabaseType::OPERATIONAL))->toBe([
        Database\Seeders\Operational\ReferenceDataSeeder::class,
        Database\Seeders\Operational\MaterialSeeder::class,
    ]);
});

it('builds a mysql configuration entirely from the registry row', function () {
    $tenant = Tenant::factory()->create();

    $database = TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::PRIMARY,
        'driver' => DatabaseDriver::MYSQL,
        'host' => '10.0.0.5',
        'port' => '3308',
        'database' => 'acme_primary',
        'username' => 'acme',
        'password' => 's3cret',
    ]);

    $config = app(TenantConnectionFactory::class)->make($database);

    expect($config['driver'])->toBe('mysql')
        ->and($config['host'])->toBe('10.0.0.5')
        ->and((string) $config['port'])->toBe('3308')
        ->and($config['database'])->toBe('acme_primary')
        ->and($config['username'])->toBe('acme');

    // PDO expects plaintext credentials; encryption is the registry model's responsibility.
    expect($config['password'])->toBe('s3cret')
        ->and($database->getRawPassword())->not->toBe('s3cret')
        ->and(Crypt::decryptString($database->getRawPassword()))->toBe('s3cret');
});

it('builds a sqlite configuration from the generated file path', function () {
    $tenant = Tenant::factory()->create();

    $database = TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::OPERATIONAL,
        'driver' => DatabaseDriver::SQLITE,
        'path' => storage_path('framework/testing/acme.sqlite'),
    ]);

    $config = app(TenantConnectionFactory::class)->make($database);

    expect($config['driver'])->toBe('sqlite')
        ->and($config['database'])->toBe($database->path)
        ->and($config['foreign_key_constraints'])->toBeTrue()
        ->and($config['busy_timeout'])->toBe(5000)
        ->and($config['journal_mode'])->toBe('WAL');
});

it('refuses to build a sqlite configuration without a usable path', function () {
    $tenant = Tenant::factory()->create();

    $database = TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::OPERATIONAL,
        'driver' => DatabaseDriver::SQLITE,
        'path' => null,
        'database' => null,
    ]);

    expect(fn () => app(TenantConnectionFactory::class)->make($database))
        ->toThrow(TenantException::class, 'no usable path');
});

it('is registered as a shared singleton', function () {
    expect(app(TenantConnectionFactory::class))->toBe(app(TenantConnectionFactory::class));
});
