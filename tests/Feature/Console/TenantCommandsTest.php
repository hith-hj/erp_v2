<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 13 — Artisan commands (Step 13 / Spec §21)
|--------------------------------------------------------------------------
*/

use App\Actions\Tenants\ProvisionTenant;
use App\DTO\CreateTenantDTO;
use App\Enums\DatabaseType;
use App\Enums\PlanLimit;
use App\Enums\TenantStatus;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->plan = Plan::factory()->create([
        'limits_json' => [
            PlanLimit::MAX_OPERATIONAL_DATABASES->value => 3,
            PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 100,
        ],
        'is_system_default' => true,
    ]);

    $this->dto = new CreateTenantDTO(
        tenantName: 'ACME GmbH',
        domain: 'acme.localhost',
        adminEmail: 'admin@acme.test',
        adminPassword: 'super-secret-password',
        planId: null,
        primaryDriver: 'sqlite',
        operationalDriver: 'sqlite',
    );

    // `tenant:create` resolves the system-default plan for a null planId, but
    // ProvisionTenant is handed the DTO verbatim and fails closed without one.
    // Tests that call ProvisionTenant directly therefore name the plan.
    $this->plannedDto = new CreateTenantDTO(
        tenantName: 'ACME GmbH',
        domain: 'acme.localhost',
        adminEmail: 'admin@acme.test',
        adminPassword: 'super-secret-password',
        planId: (string) $this->plan->id,
        primaryDriver: 'sqlite',
        operationalDriver: 'sqlite',
    );
});

it('provisions a tenant with tenant:create', function () {
    $this->artisan('tenant:create', [
        '--name' => 'ACME GmbH',
        '--domain' => 'ACME.Localhost',
        '--admin-email' => 'admin@acme.test',
        '--admin-password' => 'super-secret-password',
        '--driver' => 'sqlite',
    ])->assertExitCode(0);

    $tenant = Tenant::query()->sole();

    expect($tenant->name)->toBe('ACME GmbH')
        ->and($tenant->status)->toBe(TenantStatus::ACTIVE)
        ->and($tenant->domains()->where('domain', 'acme.localhost')->exists())->toBeTrue()
        ->and($tenant->databases()->where('type', DatabaseType::PRIMARY)->count())->toBe(1)
        ->and($tenant->databases()->where('type', DatabaseType::OPERATIONAL)->count())->toBe(1);
});

it('assigns the system-default plan in tenant:create', function () {
    $this->artisan('tenant:create', [
        '--name' => 'ACME GmbH',
        '--domain' => 'acme.localhost',
        '--admin-email' => 'admin@acme.test',
        '--admin-password' => 'super-secret-password',
    ])->assertExitCode(0);

    expect(Tenant::query()->sole()->currentPlan()?->id)->toBe($this->plan->id);
});

it('rejects invalid input in tenant:create without provisioning', function () {
    $this->artisan('tenant:create', [
        '--name' => 'ACME GmbH',
        '--domain' => 'acme.localhost',
        '--admin-email' => 'admin@acme.test',
        '--admin-password' => 'short',
    ])->assertExitCode(2);

    expect(Tenant::query()->count())->toBe(0);
});

it('rejects an unsupported driver in tenant:create', function () {
    $this->artisan('tenant:create', [
        '--name' => 'ACME GmbH',
        '--domain' => 'acme.localhost',
        '--admin-email' => 'admin@acme.test',
        '--admin-password' => 'super-secret-password',
        '--driver' => 'postgres',
    ])->assertExitCode(2);

    expect(Tenant::query()->count())->toBe(0);
});

it('fails when no system-default plan exists in tenant:create', function () {
    $this->plan->update(['is_system_default' => false]);

    $this->artisan('tenant:create', [
        '--name' => 'ACME GmbH',
        '--domain' => 'acme.localhost',
        '--admin-email' => 'admin@acme.test',
        '--admin-password' => 'super-secret-password',
    ])->assertExitCode(2);
});

it('migrates a tenant primary database with tenant:migrate-primary', function () {
    $tenant = create_tenant_with_domain('acme.localhost', ['plan' => $this->plan->id]);

    // Created but deliberately *not* migrated yet.
    create_tenant_sqlite_database($tenant, DatabaseType::PRIMARY);

    $this->artisan('tenant:migrate-primary', ['--tenant' => $tenant->id])
        ->assertExitCode(0);

    expect(Schema::connection('primary')->hasTable('users'))->toBeTrue()
        ->and(Schema::connection('primary')->hasTable('roles'))->toBeTrue();
});

it('skips a tenant that has no primary database in tenant:migrate-primary', function () {
    $tenant = create_tenant_with_domain('acme.localhost', ['plan' => $this->plan->id]);

    // The harness's `primary` connection is a fresh :memory: database that the
    // tenancy schema was migrated into, so the meaningful assertion is that the
    // command reports a skip and leaves this tenant's registry untouched.
    expect($tenant->primaryDatabase())->toBeNull();

    $this->artisan('tenant:migrate-primary')
        ->expectsOutputToContain('skipped')
        ->assertExitCode(0);

    expect($tenant->primaryDatabase())->toBeNull();
});

it('fails when the tenant does not exist in tenant:migrate-primary', function () {
    $this->artisan('tenant:migrate-primary', ['--tenant' => '01ARZ3NDEKTSV4RRFFQ69G5FAV'])
        ->assertExitCode(1);
});

it('migrates operational databases with tenant:migrate-operational', function () {
    $tenant = create_tenant_with_domain('acme.localhost', ['plan' => $this->plan->id]);

    // Active but deliberately *not* migrated yet.
    create_tenant_sqlite_database($tenant, DatabaseType::OPERATIONAL, ['is_default' => true]);

    $this->artisan('tenant:migrate-operational', ['--tenant' => $tenant->id])
        ->assertExitCode(0);

    expect(Schema::connection('operational')->hasTable('materials'))->toBeTrue();
});

it('fails when the requested operational database does not exist', function () {
    $tenant = create_tenant_with_domain('acme.localhost', ['plan' => $this->plan->id]);

    $this->artisan('tenant:migrate-operational', [
        '--tenant' => $tenant->id,
        '--database' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
    ])->assertExitCode(1);
});

it('adds an operational database with tenant:database:add', function () {
    $tenant = app(ProvisionTenant::class)->handle(
        new CreateTenantDTO(
            tenantName: 'ACME GmbH',
            domain: 'acme.localhost',
            adminEmail: 'admin@acme.test',
            adminPassword: 'super-secret-password',
            planId: (string) $this->plan->id,
            primaryDriver: 'sqlite',
            operationalDriver: 'sqlite',
        )
    );

    $before = $tenant->databases()->count();

    $this->artisan('tenant:database:add', [
        '--tenant' => $tenant->id,
        '--driver' => 'sqlite',
        '--name' => 'germany',
        '--default' => true,
    ])->assertExitCode(0);

    $database = $tenant->databases()->where('name', 'germany')->firstOrFail();

    expect($tenant->databases()->count())->toBe($before + 1)
        ->and($database->status)->toBe(App\Enums\DatabaseStatus::ACTIVE)
        ->and($database->is_default)->toBeTrue()
        ->and(Schema::connection('operational')->hasTable('materials'))->toBeTrue();
});

it('enforces the plan cap in tenant:database:add', function () {
    $capped = Plan::factory()->create([
        'limits_json' => [
            PlanLimit::MAX_OPERATIONAL_DATABASES->value => 1,
            PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 100,
        ],
    ]);

    $tenant = app(ProvisionTenant::class)->handle(
        new CreateTenantDTO(
            tenantName: 'Capped GmbH',
            domain: 'capped.localhost',
            adminEmail: 'admin@capped.test',
            adminPassword: 'super-secret-password',
            planId: (string) $capped->id,
            primaryDriver: 'sqlite',
            operationalDriver: 'sqlite',
        )
    );

    $before = $tenant->databases()->count();

    $this->artisan('tenant:database:add', [
        '--tenant' => $tenant->id,
        '--driver' => 'sqlite',
        '--name' => 'second',
    ])->assertExitCode(1);

    // Fail closed: nothing was created.
    expect($tenant->databases()->count())->toBe($before);
});

it('requires a tenant in tenant:database:add', function () {
    $this->artisan('tenant:database:add', ['--driver' => 'sqlite'])->assertExitCode(2);

    $this->artisan('tenant:database:add', [
        '--tenant' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
        '--driver' => 'sqlite',
    ])->assertExitCode(1);
});

it('lists all databases without migrating in tenancy:migrate-all --dry-run', function () {
    $tenant = create_tenant_with_domain('acme.localhost', ['plan' => $this->plan->id]);
    create_tenant_sqlite_database($tenant, DatabaseType::PRIMARY);
    create_tenant_sqlite_database($tenant, DatabaseType::OPERATIONAL, ['is_default' => true]);

    $this->artisan('tenancy:migrate-all', [
        '--tenant' => $tenant->id,
        '--dry-run' => true,
    ])
        ->expectsOutputToContain('would run database/migrations/central')
        ->expectsOutputToContain('would migrate primary')
        ->expectsOutputToContain('would migrate operational')
        ->assertExitCode(0);
});

it('migrates central and tenant databases with tenancy:migrate-all', function () {
    $tenant = app(ProvisionTenant::class)->handle($this->plannedDto);

    $this->artisan('tenancy:migrate-all', ['--tenant' => $tenant->id])
        ->expectsOutputToContain('migrated.')
        ->assertExitCode(0);

    expect(Schema::connection('primary')->hasTable('users'))->toBeTrue()
        ->and(Schema::connection('operational')->hasTable('materials'))->toBeTrue();
});

it('previews and initializes an empty central database', function () {
    DB::purge('central');

    $this->artisan('tenancy:migrate-all', ['--dry-run' => true])
        ->expectsOutputToContain('would run database/migrations/central')
        ->assertSuccessful();
    expect(Schema::connection('central')->hasTable('tenants'))->toBeFalse();

    $this->artisan('tenancy:migrate-all')
        ->expectsOutputToContain('1 database(s) migrated.')
        ->assertSuccessful();
    expect(Schema::connection('central')->hasTable('tenants'))->toBeTrue();
});

it('requires confirmation before refreshing all databases', function () {
    $this->artisan('tenancy:migrate-all', ['--fresh' => true])
        ->expectsOutputToContain('--force is required')
        ->assertExitCode(2);
});

it('rejects a tenant filter with a full refresh', function () {
    $this->artisan('tenancy:migrate-all', [
        '--fresh' => true,
        '--force' => true,
        '--tenant' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
    ])->assertExitCode(2);
});

it('can skip the central registry snapshot during a full refresh', function () {
    $this->artisan('tenancy:migrate-all', [
        '--fresh' => true,
        '--force' => true,
        '--no-snapshot' => true,
        '--dry-run' => true,
    ])
        ->expectsOutputToContain('snapshot disabled')
        ->assertExitCode(0);
});
