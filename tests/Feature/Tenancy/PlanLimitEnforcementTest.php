<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 15 — Plan-limit enforcement (Step 15.10 / Spec §29, §35)
|--------------------------------------------------------------------------
|
| "Free plan with max_operational_databases=2: 3rd DB → 403/422."
| "SQLite > 250 MB → further writes rejected."
| "Cross-tenant DB selection → rejected."
|
*/

use App\Actions\Databases\AddOperationalDatabase;
use App\Enums\DatabaseDriver;
use App\Enums\PlanLimit;
use App\Exceptions\PlanLimitExceededException;
use App\Http\Middleware\RequireOperationalDatabase;
use App\Models\Central\Plan;
use App\Models\Operational\Material;
use App\Services\Database\TenantConnectionManager;

it('rejects the third operational database on a plan capped at two', function () {
    $plan = Plan::factory()->create([
        'limits_json' => [
            PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2,
            PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 250,
        ],
    ]);

    $tenant = create_tenant_with_domain('acme.localhost', ['plan' => $plan->id]);
    create_tenant_primary_database($tenant);

    $addDatabase = app(AddOperationalDatabase::class);

    $addDatabase->handle($tenant, DatabaseDriver::SQLITE, 'germany');
    $addDatabase->handle($tenant, DatabaseDriver::SQLITE, 'france');

    expect($tenant->activeOperationalDatabases()->count())->toBe(2);

    // The third one is refused, and nothing is written for it.
    expect(fn () => $addDatabase->handle($tenant, DatabaseDriver::SQLITE, 'spain'))
        ->toThrow(PlanLimitExceededException::class);

    // primary + germany + france — and no 'spain' row.
    expect($tenant->databases()->count())->toBe(3)
        ->and($tenant->databases()->where('name', 'spain')->exists())->toBeFalse()
        ->and($tenant->activeOperationalDatabases()->count())->toBe(2);
});

it('rejects further operational writes once the size cap is exceeded', function () {
    $plan = Plan::factory()->create([
        'limits_json' => [
            PlanLimit::MAX_OPERATIONAL_DATABASES->value => 5,
            PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 1,
        ],
    ]);

    $acme = create_tenant_with_domain('acme.localhost', ['plan' => $plan->id]);
    create_tenant_primary_database($acme);

    // Already over the 1 MB cap.
    $operationalDatabase = create_operational_database($acme, ['size_bytes' => 2 * 1_048_576]);
    $file = fopen($operationalDatabase->path, 'c+b');
    ftruncate($file, 2 * 1_048_576);
    fclose($file);

    $user = create_tenant_user();
    grant_operational_database_access($user, $operationalDatabase);

    $this->actingAs($user, 'tenant')
        ->withSession([RequireOperationalDatabase::SESSION_KEY => $operationalDatabase->id])
        ->post('http://acme.localhost/materials', ['name' => 'Steel Plate'])
        ->assertForbidden();

    // Fail closed: the write never landed.
    app(TenantConnectionManager::class)->initialize($operationalDatabase);

    expect(Material::query()->count())->toBe(0);
});

it('keeps ACME selecting its own operational database while refusing Globex', function () {
    // ACME's user and grant must be created while the `primary` connection
    // points at ACME's own database — otherwise the grant would land in
    // Globex's primary database (they are never cross-connected).
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);
    $acmeOwn = create_operational_database($acme, ['name' => 'acme-germany']);

    $acmeUser = create_tenant_user('admin@acme.test');
    $acmeUser->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));
    grant_operational_database_access($acmeUser, $acmeOwn);

    $globex = create_tenant_with_domain('globex.localhost');
    create_tenant_primary_database($globex);
    $globexOwn = create_operational_database($globex, ['name' => 'globex-germany']);

    // ACME can select its own operational database…
    $this->actingAs($acmeUser, 'tenant')
        ->post('http://acme.localhost/databases/select', ['database' => $acmeOwn->id])
        ->assertRedirect('http://acme.localhost/databases');

    expect(session(RequireOperationalDatabase::SESSION_KEY))->toBe($acmeOwn->id);

    // …but never Globex's: the lookup is tenant-scoped, so that identifier
    // simply does not resolve on this host.
    $this->actingAs($acmeUser, 'tenant')
        ->post('http://acme.localhost/databases/select', ['database' => $globexOwn->id])
        ->assertNotFound();

    expect(session(RequireOperationalDatabase::SESSION_KEY))->toBe($acmeOwn->id);
});

it('discards a newly provisioned database exceeding the individual size cap', function () {
    $plan = Plan::factory()->create(['limits_json' => ['max_operational_databases' => 5, 'max_database_size_mb' => 0, 'max_total_database_size_mb' => 100]]);
    $tenant = create_tenant_with_domain('acme.localhost', ['plan' => $plan->id]);
    create_tenant_primary_database($tenant);

    expect(fn () => app(AddOperationalDatabase::class)->handle($tenant, DatabaseDriver::SQLITE, 'too-large'))
        ->toThrow(PlanLimitExceededException::class, 'per-database maximum');
    expect($tenant->operationalDatabases()->count())->toBe(0);
});

it('blocks operational requests when measured individual size exceeds the plan cap', function () {
    $plan = Plan::factory()->create(['limits_json' => ['max_database_size_mb' => 0, 'max_total_database_size_mb' => 100]]);
    $tenant = create_tenant_with_domain('acme.localhost', ['plan' => $plan->id]);
    create_tenant_primary_database($tenant);
    $database = create_operational_database($tenant, ['size_bytes' => 0]);
    $user = create_tenant_user();
    grant_operational_database_access($user, $database);
    $this->actingAs($user, 'tenant')->post('http://acme.localhost/materials', ['name' => 'Blocked'])
        ->assertForbidden();
    expect($database->fresh()->size_bytes)->toBeGreaterThan(0);
});
