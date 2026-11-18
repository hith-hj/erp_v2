<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Tenant provisioning
|--------------------------------------------------------------------------
|
| Covers the end-to-end pipeline (ProvisionTenant → CreateTenant +
| TenantProvisioner) and the failure modes that must never leave a
| half-built tenant looking usable.
|
*/

use App\Actions\Databases\AddOperationalDatabase;
use App\Actions\Databases\ProvisionTenantDatabase;
use App\Actions\Tenants\CreateTenant;
use App\Actions\Tenants\DeleteTenant;
use App\Actions\Tenants\ProvisionTenant;
use App\DTO\CreateTenantDTO;
use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Enums\PlanLimit;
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
use App\Services\Database\TenantConnectionManager;
use App\Services\Database\TenantProvisioner;
use App\Services\Tenancy\TenantSessionManager;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->plan = Plan::factory()->create([
        'limits_json' => [
            PlanLimit::MAX_OPERATIONAL_DATABASES->value => 5,
            PlanLimit::MAX_DATABASE_SIZE_MB->value => 100,
            PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 500,
        ],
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

/**
 * Re-bind the `operational` connection to the tenant's default operational database.
 *
 * Provisioning leaves the connection pointing at the most recently provisioned
 * database, which is *not* necessarily the default one once more operational databases
 * have been added.
 */
function bind_default_operational(Tenant $tenant): TenantDatabase
{
    $default = $tenant->databases()
        ->where('type', DatabaseType::OPERATIONAL)
        ->where('is_default', true)
        ->firstOrFail();

    app(TenantConnectionManager::class)->initialize($default);

    return $default;
}

// ─────────────────────────────────────────────────────────────────────────────
//  Step 1 — the central record
// ─────────────────────────────────────────────────────────────────────────────

it('CreateTenant creates a provisioning tenant with its primary domain', function () {
    $tenant = app(CreateTenant::class)->handle(
        provisioning_dto(['planId' => $this->plan->id])
    );

    expect($tenant->status)->toBe(TenantStatus::PROVISIONING)
        ->and($tenant->currentPlan()?->id)->toBe($this->plan->id)
        ->and($tenant->domains()->count())->toBe(1)
        ->and($tenant->domains()->first()->domain)->toBe('acme.localhost')
        ->and($tenant->domains()->first()->is_primary)->toBeTrue();
});

it('CreateTenant rejects invalid input without writing anything', function () {
    $dto = provisioning_dto(['adminEmail' => 'not-an-email', 'adminPassword' => 'short']);

    expect(fn () => app(CreateTenant::class)->handle($dto))->toThrow(RuntimeException::class);

    expect(Tenant::count())->toBe(0);
});

// ─────────────────────────────────────────────────────────────────────────────
//  Step 2 — the full pipeline
// ─────────────────────────────────────────────────────────────────────────────

it('ProvisionTenant runs the full pipeline and leaves the tenant active', function () {
    $tenant = app(ProvisionTenant::class)
        ->handle(provisioning_dto(['planId' => $this->plan->id]))
        ->refresh();

    $default = bind_default_operational($tenant);

    expect($tenant->status)->toBe(TenantStatus::ACTIVE);

    $primary = $tenant->databases()->where('type', DatabaseType::PRIMARY)->firstOrFail();
    expect($primary->status)->toBe(DatabaseStatus::ACTIVE);

    // The primary schema was migrated and seeded.
    expect(Role::query()->orderBy('name')->pluck('name')->all())
        ->toEqualCanonicalizing(Database\Seeders\Primary\RbacSeeder::ROLES);

    expect(TenantSetting::where('key', 'locale')->value('value'))->toBe('en');

    // The default operational database was migrated, seeded and measured.
    expect($default->status)->toBe(DatabaseStatus::ACTIVE)
        ->and($default->path)->not->toBeNull()
        ->and(file_exists($default->path))->toBeTrue()
        ->and($default->size_bytes)->toBeGreaterThan(0);

    expect(Material::query()->count())->toBe(3);
    expect(App\Models\Operational\Unit::query()->pluck('code')->all())
        ->toEqualCanonicalizing(['PC', 'BOX', 'KG', 'G', 'L', 'ML', 'M', 'CM']);
    expect(App\Models\Operational\Currency::where('default_slot', 1)->sole()->code)->toBe('USD')
        ->and(App\Models\Operational\Currency::pluck('code')->all())->toEqualCanonicalizing(['USD', 'EUR', 'SYP', 'TRY']);
    expect(App\Models\Operational\PartnerType::query()->pluck('name', 'code')->all())
        ->toBe(['CUSTOMER' => 'Customer', 'VENDOR' => 'Vendor']);

    // The admin exists, holds the admin role, and can reach the default source.
    $admin = PrimaryUser::where('email', 'admin@acme.test')->firstOrFail();
    expect($admin->hasRole('admin'))->toBeTrue()
        ->and($admin->canAccessDatabase($default))->toBeTrue();
});

it('ProvisionTenant marks the tenant failed instead of active on failure', function () {
    $tenant = app(CreateTenant::class)->handle(provisioning_dto(['planId' => $this->plan->id]));

    $badDto = provisioning_dto(['planId' => $this->plan->id, 'adminPassword' => 'short']);

    expect(fn () => app(TenantProvisioner::class)->provision($tenant, $badDto))
        ->toThrow(TenantException::class, 'Invalid tenant admin credentials');

    expect($tenant->refresh()->status)->toBe(TenantStatus::FAILED);
});

it('rejects provisioning when the plan permits no operational database', function () {
    $emptyPlan = Plan::factory()->create([
        'limits_json' => [
            PlanLimit::MAX_OPERATIONAL_DATABASES->value => 0,
            PlanLimit::MAX_DATABASE_SIZE_MB->value => 100,
            PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 100,
        ],
    ]);

    $tenant = app(CreateTenant::class)->handle(provisioning_dto(['planId' => $emptyPlan->id]));

    expect(fn () => app(TenantProvisioner::class)->provision(
        $tenant,
        provisioning_dto(['planId' => $emptyPlan->id])
    ))->toThrow(PlanLimitExceededException::class);

    expect($tenant->refresh()->status)->toBe(TenantStatus::FAILED);
});

it('fails closed when the tenant has no subscription', function () {
    $tenant = Tenant::factory()->unsubscribed()->create(['status' => TenantStatus::PROVISIONING]);

    expect(fn () => app(TenantProvisioner::class)->provision($tenant, provisioning_dto()))
        ->toThrow(TenantException::class, 'No plan assigned');

    expect($tenant->refresh()->status)->toBe(TenantStatus::FAILED);

    // Nothing was provisioned before the guard rejected the tenant.
    expect($tenant->databases()->count())->toBe(0);
});

// ─────────────────────────────────────────────────────────────────────────────
//  The shared provisioning primitive
// ─────────────────────────────────────────────────────────────────────────────

it('ProvisionTenantDatabase provisions either type through one code path', function () {
    $tenant = Tenant::factory()->subscribed($this->plan->id)->create(['status' => TenantStatus::ACTIVE]);

    $primary = app(ProvisionTenantDatabase::class)->handle($tenant, DatabaseType::PRIMARY);
    $operational = app(ProvisionTenantDatabase::class)->handle($tenant, DatabaseType::OPERATIONAL);

    expect($primary->name)->toBe('primary')
        ->and($primary->status)->toBe(DatabaseStatus::ACTIVE)
        ->and(file_exists($primary->path))->toBeTrue();

    expect($operational->name)->toStartWith('operational-')
        ->and($operational->status)->toBe(DatabaseStatus::ACTIVE)
        ->and($operational->is_default)->toBeFalse()
        ->and(file_exists($operational->path))->toBeTrue();

    // Each type got its own schema and its own seeders.
    expect(Schema::connection('primary')->hasTable('roles'))->toBeTrue();
    expect(Schema::connection('operational')->hasTable('materials'))->toBeTrue();
});

it('ProvisionTenantDatabase names the tenant default operational database "default"', function () {
    $tenant = Tenant::factory()->subscribed($this->plan->id)->create(['status' => TenantStatus::ACTIVE]);

    $default = app(ProvisionTenantDatabase::class)->handle(
        $tenant,
        DatabaseType::OPERATIONAL,
        isDefault: true,
    );

    expect($default->name)->toBe('default')
        ->and($default->is_default)->toBeTrue();
});

// ─────────────────────────────────────────────────────────────────────────────
//  Adding a operational database to an existing tenant
// ─────────────────────────────────────────────────────────────────────────────

it('AddOperationalDatabase provisions, migrates, seeds and grants access', function () {
    $tenant = app(ProvisionTenant::class)->handle(provisioning_dto(['planId' => $this->plan->id]));

    // The grant must be written while `primary` points at this tenant's own
    // database, otherwise it lands in the wrong tenant.
    app(TenantConnectionManager::class)->configure(
        $tenant->databases()->where('type', DatabaseType::PRIMARY)->firstOrFail()
    );

    $manager = PrimaryUser::create([
        'name' => 'Ops Manager',
        'email' => 'manager@acme.test',
        'password' => 'manager-secret-password',
    ]);

    $extra = app(AddOperationalDatabase::class)->handle(
        $tenant,
        DatabaseDriver::SQLITE,
        grantAccessTo: $manager,
    );

    expect($extra->status)->toBe(DatabaseStatus::ACTIVE)
        ->and($extra->is_default)->toBeFalse()
        ->and(file_exists($extra->path))->toBeTrue()
        ->and($manager->refresh()->canAccessDatabase($extra))->toBeTrue();
});

it('AddOperationalDatabase enforces the plan cap before creating anything', function () {
    $capped = Plan::factory()->create([
        'limits_json' => [
            PlanLimit::MAX_OPERATIONAL_DATABASES->value => 1,
            PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 500,
        ],
    ]);

    $tenant = app(ProvisionTenant::class)->handle(provisioning_dto(['planId' => $capped->id]));

    $before = $tenant->databases()->count();

    expect(fn () => app(AddOperationalDatabase::class)->handle($tenant, DatabaseDriver::SQLITE))
        ->toThrow(PlanLimitExceededException::class);

    expect($tenant->databases()->count())->toBe($before);
});

it('AddOperationalDatabase demotes the previous default when promoting a new one', function () {
    $tenant = app(ProvisionTenant::class)->handle(provisioning_dto(['planId' => $this->plan->id]));

    $original = $tenant->databases()
        ->where('type', DatabaseType::OPERATIONAL)
        ->where('is_default', true)
        ->firstOrFail();

    $promoted = app(AddOperationalDatabase::class)->handle(
        $tenant,
        DatabaseDriver::SQLITE,
        'germany',
        isDefault: true,
    );

    // Exactly one default per tenant — the invariant the operational database
    // auto-selection depends on.
    expect($tenant->activeOperationalDatabases()->where('is_default', true)->count())->toBe(1)
        ->and($original->refresh()->is_default)->toBeFalse()
        ->and($promoted->is_default)->toBeTrue();
});

it('AddOperationalDatabase refuses to grant access to a user of another tenant', function () {
    $acme = app(ProvisionTenant::class)->handle(provisioning_dto(['planId' => $this->plan->id]));
    app(TenantConnectionManager::class)->configure(
        $acme->databases()->where('type', DatabaseType::PRIMARY)->firstOrFail()
    );

    // `primary` still points at ACME, so ACME's *own* user — not the one the
    // Globex provisioning just created — is the foreign user for Globex. A
    // distinct address is required: ACME's admin already exists.
    $acmeUser = PrimaryUser::create([
        'name' => 'ACME Owner',
        'email' => 'owner@acme.test',
        'password' => 'acme-secret-password',
    ]);

    $globex = app(ProvisionTenant::class)->handle(provisioning_dto([
        'planId' => $this->plan->id,
        'tenantName' => 'Globex',
        'domain' => 'globex.localhost',
        'adminEmail' => 'admin@globex.test',
    ]));

    // `primary` still points at ACME, so ACME's user is a foreign user here.
    expect(fn () => app(AddOperationalDatabase::class)->handle(
        $globex,
        DatabaseDriver::SQLITE,
        grantAccessTo: $acmeUser,
    ))->toThrow(RuntimeException::class, 'does not belong to tenant');

    // Fail closed: only the default operational database provisioning created.
    expect($globex->databases()->where('type', DatabaseType::OPERATIONAL)->count())->toBe(1);
});

it('AddOperationalDatabase refuses to grant access without an active primary database', function () {
    $tenant = Tenant::factory()->subscribed($this->plan->id)->create(['status' => TenantStatus::ACTIVE]);

    expect(fn () => app(AddOperationalDatabase::class)->handle(
        $tenant,
        DatabaseDriver::SQLITE,
        grantAccessTo: new PrimaryUser(),
    ))->toThrow(TenantException::class, 'no active primary database');
});

it('keeps exactly one default operational database however often it is promoted', function () {
    $tenant = app(ProvisionTenant::class)->handle(provisioning_dto(['planId' => $this->plan->id]));

    $add = app(AddOperationalDatabase::class);

    $germany = $add->handle($tenant, DatabaseDriver::SQLITE, 'germany', isDefault: true);
    $france = $add->handle($tenant, DatabaseDriver::SQLITE, 'france', isDefault: true);
    $italy = $add->handle($tenant, DatabaseDriver::SQLITE, 'italy');

    // The invariant is owned by the aggregate, so it holds no matter which
    // database was promoted last or how many times promotion happened.
    expect($tenant->operationalDatabases()->where('is_default', true)->count())->toBe(1)
        ->and($france->refresh()->is_default)->toBeTrue()
        ->and($germany->refresh()->is_default)->toBeFalse()
        ->and($italy->refresh()->is_default)->toBeFalse()
        ->and($tenant->defaultOperationalDatabase()?->id)->toBe($france->id);
});

it('never auto-selects a suspended default', function () {
    $tenant = app(ProvisionTenant::class)->handle(provisioning_dto(['planId' => $this->plan->id]));

    $default = $tenant->defaultOperationalDatabase();
    expect($default)->not->toBeNull();

    $default->update(['status' => DatabaseStatus::SUSPENDED]);

    // A suspended database must not be handed out as the implicit default,
    // even though it is still flagged as the tenant default.
    expect($tenant->defaultOperationalDatabase())->toBeNull();
});

it('refuses to promote a database that belongs to another tenant', function () {
    $acme = Tenant::factory()->subscribed($this->plan->id)->create(['status' => TenantStatus::ACTIVE]);
    $globex = Tenant::factory()->subscribed($this->plan->id)->create(['status' => TenantStatus::ACTIVE]);

    $foreign = create_tenant_sqlite_database($globex, DatabaseType::OPERATIONAL, ['is_default' => true]);

    expect(fn () => $acme->promoteDefaultOperationalDatabase($foreign))
        ->toThrow(TenantException::class, 'does not belong to tenant');
});

it('refuses to promote a primary database to default', function () {
    $tenant = Tenant::factory()->subscribed($this->plan->id)->create(['status' => TenantStatus::ACTIVE]);

    $primary = create_tenant_sqlite_database($tenant, DatabaseType::PRIMARY);

    expect(fn () => $tenant->promoteDefaultOperationalDatabase($primary))
        ->toThrow(TenantException::class, 'Only an operational database');
});

// ─────────────────────────────────────────────────────────────────────────────
//  Teardown
// ─────────────────────────────────────────────────────────────────────────────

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

it('DeleteTenant removes the tenant directory it owns', function () {
    $tenant = app(ProvisionTenant::class)->handle(provisioning_dto(['planId' => $this->plan->id]));

    $directory = config('tenancy.storage_path').DIRECTORY_SEPARATOR.$tenant->id;
    expect(File::isDirectory($directory))->toBeTrue();

    app(DeleteTenant::class)->handle($tenant);

    expect(File::isDirectory($directory))->toBeFalse();
});

it('DeleteTenant revokes the tenant sessions so none outlive the tenant', function () {
    $tenant = app(ProvisionTenant::class)->handle(provisioning_dto(['planId' => $this->plan->id]));
    $other = Tenant::factory()->create();

    create_tenant_session('doomed-session-1', $tenant);
    create_tenant_session('doomed-session-2', $tenant);
    create_tenant_session('survivor-session-1', $other);

    // Deleting a tenant is driven from the *central* host, whose own session
    // context points at the central table. The revocation must still find the
    // tenant's rows.
    config([
        'session.table' => (string) config('session.tables.central'),
        'session.connection' => (string) config('session.connections.central'),
    ]);

    app(DeleteTenant::class)->handle($tenant);

    $sessions = app(TenantSessionManager::class);

    expect($sessions->countFor($tenant))->toBe(0)
        ->and($sessions->countFor($other))->toBe(1);
});

it('AddOperationalDatabase leaves the default untouched when not promoting', function () {
    $tenant = app(ProvisionTenant::class)->handle(provisioning_dto(['planId' => $this->plan->id]));

    $original = $tenant->databases()
        ->where('type', DatabaseType::OPERATIONAL)
        ->where('is_default', true)
        ->firstOrFail();

    app(AddOperationalDatabase::class)->handle($tenant, DatabaseDriver::SQLITE, 'france');

    expect($original->refresh()->is_default)->toBeTrue();
});
it('ProvisionTenantDatabase performs no plan-limit check of its own', function () {
    // The primitive is the low-level step; the cap belongs to the use case that
    // knows *why* the database is being created. A tenant at its cap can still
    // be handed to the primitive directly.
    $capped = Plan::factory()->create([
        'limits_json' => [
            PlanLimit::MAX_OPERATIONAL_DATABASES->value => 0,
            PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 1,
        ],
    ]);

    $tenant = Tenant::factory()->subscribed($capped->id)->create(['status' => TenantStatus::ACTIVE]);

    $database = app(ProvisionTenantDatabase::class)->handle($tenant, DatabaseType::OPERATIONAL);

    expect($database->status)->toBe(DatabaseStatus::ACTIVE);
});

it('CreateTenant does not create a tenant directory that nothing owns', function () {
    app(CreateTenant::class)->handle(provisioning_dto(['planId' => $this->plan->id]));

    $root = config('tenancy.storage_path');

    // The per-tenant directory is derived from the tenant ULID and created by
    // the file manager on first use — CreateTenant must not invent its own.
    expect(File::isDirectory($root.DIRECTORY_SEPARATOR.'ACME GmbH'))->toBeFalse();
});
