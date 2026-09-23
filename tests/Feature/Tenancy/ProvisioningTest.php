<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 9 — Provisioning (Steps 9.1–9.4)
|--------------------------------------------------------------------------
*/

use App\Actions\Databases\CreateTenantDatabase;
use App\Actions\Databases\MigrateTenantDatabase;
use App\Actions\Databases\ProvisionDataSource;
use App\Actions\Tenants\CreateTenant;
use App\Actions\Tenants\DeleteTenant;
use App\Actions\Tenants\ProvisionTenant;
use App\DTO\CreateTenantDTO;
use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Enums\TenantStatus;
use App\Exceptions\PlanLimitExceededException;
use App\Exceptions\TenantException;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Models\Operational\Material;
use App\Models\Primary\Role;
use App\Models\Primary\TenantSetting;
use App\Models\Primary\User as PrimaryUser;
use App\Services\Database\DatabaseProvisioner;
use App\Services\Database\OperationalDatabaseManager;
use App\Services\Database\PrimaryDatabaseManager;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->plan = Plan::factory()->create([
        'max_operational_databases' => 5,
        'max_database_size_mb' => 100,
        'max_total_database_size_mb' => 500,
    ]);
});

function provisioning_dto(array $overrides = []): CreateTenantDTO
{
    return new CreateTenantDTO(...array_merge([
        'tenantName' => 'ACME GmbH',
        'domain' => 'acme.localhost',
        'adminEmail' => 'admin@acme.test',
        'adminPassword' => 'super-secret-password',
        'planId' => null,
        'primaryDriver' => 'sqlite',
        'operationalDriver' => 'sqlite',
    ], $overrides));
}

it('CreateTenant creates a provisioning tenant with its primary domain', function () {
    $dto = provisioning_dto(['planId' => $this->plan->id]);

    $tenant = app(CreateTenant::class)->handle($dto);

    expect($tenant->status)->toBe(TenantStatus::PROVISIONING)
        ->and($tenant->plan()->first()->id)->toBe($this->plan->id)
        ->and($tenant->domains()->count())->toBe(1)
        ->and($tenant->domains()->first()->domain)->toBe('acme.localhost')
        ->and($tenant->domains()->first()->is_primary)->toBeTrue();
});

it('CreateTenant rejects invalid input without writing anything', function () {
    $dto = provisioning_dto(['adminEmail' => 'not-an-email', 'adminPassword' => 'short']);

    expect(fn () => app(CreateTenant::class)->handle($dto))->toThrow(RuntimeException::class);

    expect(Tenant::count())->toBe(0);
});

it('ProvisionTenant runs the full pipeline and leaves the tenant active', function () {
    $dto = provisioning_dto(['planId' => $this->plan->id]);

    $tenant = app(ProvisionTenant::class)->handle($dto)->refresh();

    // Refresh the operational connection so Operational models query the
    // tenant's own default database (provisioning leaves it on the extra DS).
    $defaultProbe = $tenant->databases()
        ->where('type', DatabaseType::OPERATIONAL)
        ->where('is_default', true)
        ->firstOrFail();
    app(OperationalDatabaseManager::class)->configureFrom($defaultProbe);

    expect($tenant->status)->toBe(TenantStatus::ACTIVE);

    $primary = $tenant->databases()->where('type', DatabaseType::PRIMARY)->firstOrFail();
    expect($primary->status)->toBe(DatabaseStatus::ACTIVE);

    expect(Role::query()->orderBy('name')->pluck('name')->all())
        ->toBe(['admin', 'manager', 'user']);

    expect(TenantSetting::where('key', 'locale')->value('value'))->toBe('en');

    $default = $tenant->databases()
        ->where('type', DatabaseType::OPERATIONAL)
        ->where('is_default', true)
        ->firstOrFail();
    expect($default->status)->toBe(DatabaseStatus::ACTIVE)
        ->and($default->path)->not->toBeNull()
        ->and(file_exists($default->path))->toBeTrue()
        ->and($default->size_bytes)->toBeGreaterThan(0);

    expect(Material::query()->count())->toBe(3);

    $admin = PrimaryUser::where('email', 'admin@acme.test')->firstOrFail();
    expect($admin->hasRole('admin'))->toBeTrue()
        ->and($admin->canAccessDatabase($default))->toBeTrue();
});

it('ProvisionTenant marks the tenant failed instead of active on failure', function () {
    $tenant = app(CreateTenant::class)->handle(provisioning_dto(['planId' => $this->plan->id]));

    $badDto = provisioning_dto(['planId' => $this->plan->id, 'adminPassword' => 'short']);

    expect(fn () => app(DatabaseProvisioner::class)->provision($tenant, $badDto))
        ->toThrow(TenantException::class, 'Invalid tenant admin credentials');

    expect($tenant->refresh()->status)->toBe(TenantStatus::FAILED);
});

it('provisioning rejects a tenant whose plan permits no operational database', function () {
    $emptyPlan = Plan::factory()->create([
        'max_operational_databases' => 0,
        'max_database_size_mb' => 100,
        'max_total_database_size_mb' => 100,
    ]);

    $tenant = app(CreateTenant::class)->handle(provisioning_dto(['planId' => $emptyPlan->id]));

    expect(fn () => app(DatabaseProvisioner::class)->provision(
        $tenant,
        provisioning_dto(['planId' => $emptyPlan->id])
    ))->toThrow(PlanLimitExceededException::class);

    expect($tenant->refresh()->status)->toBe(TenantStatus::FAILED);
});

it('CreateTenantDatabase enforces the plan count cap before writing', function () {
    $capped = Plan::factory()->create([
        'max_operational_databases' => 1,
        'max_database_size_mb' => 100,
        'max_total_database_size_mb' => 500,
    ]);

    $tenant = Tenant::factory()->create(['status' => TenantStatus::ACTIVE, 'plan' => $capped->id]);

    TenantDatabase::factory()->create([
        'tenant_id' => $tenant->id,
        'type' => DatabaseType::OPERATIONAL,
        'driver' => DatabaseDriver::SQLITE,
        'status' => DatabaseStatus::ACTIVE,
    ]);

    $before = TenantDatabase::where('tenant_id', $tenant->id)->count();

    expect(fn () => app(CreateTenantDatabase::class)->handle($tenant))
        ->toThrow(PlanLimitExceededException::class);

    expect(TenantDatabase::where('tenant_id', $tenant->id)->count())->toBe($before);
});

it('CreateTenantDatabase creates a provisioning registry row within limits', function () {
    $tenant = Tenant::factory()->create(['status' => TenantStatus::ACTIVE, 'plan' => $this->plan->id]);

    $db = app(CreateTenantDatabase::class)->handle($tenant, ['name' => 'germany']);

    expect($db->name)->toBe('germany')
        ->and($db->type)->toBe(DatabaseType::OPERATIONAL)
        ->and($db->status)->toBe(DatabaseStatus::PROVISIONING)
        ->and($db->is_default)->toBeFalse();
});

it('MigrateTenantDatabase migrates a provisioning primary database', function () {
    $tenant = Tenant::factory()->create(['status' => TenantStatus::ACTIVE, 'plan' => $this->plan->id]);
    $db = create_tenant_sqlite_database($tenant, DatabaseType::PRIMARY, [
        'status' => DatabaseStatus::PROVISIONING,
    ]);

    app(MigrateTenantDatabase::class)->handle($db);

    expect(Schema::connection('primary')->hasTable('users'))->toBeTrue()
        ->and(Schema::connection('primary')->hasTable('roles'))->toBeTrue();
});

it('MigrateTenantDatabase migrates a provisioning operational database', function () {
    $tenant = Tenant::factory()->create(['status' => TenantStatus::ACTIVE, 'plan' => $this->plan->id]);
    $db = create_tenant_sqlite_database($tenant, DatabaseType::OPERATIONAL, [
        'status' => DatabaseStatus::PROVISIONING,
    ]);

    app(MigrateTenantDatabase::class)->handle($db);

    expect(Schema::connection('operational')->hasTable('materials'))->toBeTrue();
});

it('ProvisionDataSource provisions, migrates, seeds and grants access', function () {
    $tenant = app(ProvisionTenant::class)->handle(provisioning_dto(['planId' => $this->plan->id]));

    app(PrimaryDatabaseManager::class)->configureFrom(
        $tenant->databases()->where('type', DatabaseType::PRIMARY)->firstOrFail()
    );

    $manager = PrimaryUser::create([
        'name' => 'Ops Manager',
        'email' => 'manager@acme.test',
        'password' => 'manager-secret-password',
    ]);

    $extra = app(ProvisionDataSource::class)->handle(
        $tenant,
        provisioning_dto(['planId' => $this->plan->id]),
        $manager
    );

    expect($extra->status)->toBe(DatabaseStatus::ACTIVE)
        ->and($extra->is_default)->toBeFalse()
        ->and(file_exists($extra->path))->toBeTrue()
        ->and($manager->refresh()->canAccessDatabase($extra))->toBeTrue();
});

it('ProvisionDataSource enforces plan limits before creating anything', function () {
    $capped = Plan::factory()->create([
        'max_operational_databases' => 1,
        'max_database_size_mb' => 100,
        'max_total_database_size_mb' => 500,
    ]);

    $tenant = app(ProvisionTenant::class)->handle(provisioning_dto(['planId' => $capped->id]));

    app(PrimaryDatabaseManager::class)->configureFrom(
        $tenant->databases()->where('type', DatabaseType::PRIMARY)->firstOrFail()
    );

    $manager = PrimaryUser::create([
        'name' => 'Ops Manager',
        'email' => 'manager@acme.test',
        'password' => 'manager-secret-password',
    ]);

    $before = TenantDatabase::where('tenant_id', $tenant->id)->count();

    expect(fn () => app(ProvisionDataSource::class)->handle(
        $tenant,
        provisioning_dto(['planId' => $capped->id]),
        $manager
    ))->toThrow(PlanLimitExceededException::class);

    expect(TenantDatabase::where('tenant_id', $tenant->id)->count())->toBe($before);
});

it('DeleteTenant tears the tenant down to deleted', function () {
    $tenant = app(ProvisionTenant::class)->handle(provisioning_dto(['planId' => $this->plan->id]));

    $paths = $tenant->databases()->whereNotNull('path')->pluck('path')->all();
    expect($paths)->not->toBeEmpty();

    $result = app(DeleteTenant::class)->handle($tenant);

    expect($result->status)->toBe(TenantStatus::DELETED)
        ->and(TenantDatabase::where('tenant_id', $tenant->id)->count())->toBe(0);

    foreach ($paths as $path) {
        // `clearstatcache()` first: the files were written through a different
        // PDO handle moments ago and PHP's stat cache may still report them.
        clearstatcache(true, $path);
        clearstatcache(true, $path.'-wal');
        clearstatcache(true, $path.'-shm');
        expect(file_exists($path))->toBeFalse();
    }
});
