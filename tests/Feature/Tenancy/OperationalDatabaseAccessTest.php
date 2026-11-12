<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 7 — RequireOperationalDatabase (Step 7.5)
|--------------------------------------------------------------------------
*/

use App\Enums\DatabaseStatus;
use App\Enums\PlanLimit;
use App\Http\Middleware\RequireOperationalDatabase;
use App\Models\Central\Plan;

beforeEach(function () {
    $this->probeUri = tenancy_probe_route([
        'web',
        'tenant-host',
        'tenant-identify',
        'tenant-primary-database',
        'require-operational-database',
    ]);
});

it('auto-selects and remembers the default operational database', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $default = create_operational_database($acme);
    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));
    grant_operational_database_access($user, $default);

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertOk()
        ->assertJsonPath('validated_operational_database', $default->id)
        ->assertJsonPath('session_operational_database', $default->id);
});

it('honours a persisted workspace database even with a different session selection', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    create_operational_database($acme);
    $germany = create_operational_database($acme, ['is_default' => false, 'name' => 'germany']);
    $acme->promoteDefaultOperationalDatabase($germany);

    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));
    grant_operational_database_access($user, $germany);

    $this->actingAs($user, 'tenant')
        ->withSession([RequireOperationalDatabase::SESSION_KEY => $germany->id])
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertOk()
        ->assertJsonPath('validated_operational_database', $germany->id)
        ->assertJsonPath('session_operational_database', $germany->id);
});

it('rejects a operational database belonging to another tenant', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $globex = create_tenant_with_domain('globex.localhost');

    create_tenant_primary_database($acme);
    $globexOperationalDatabase = create_operational_database($globex);

    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));
    grant_operational_database_access($user, $globexOperationalDatabase);

    $this->actingAs($user, 'tenant')
        ->withSession([RequireOperationalDatabase::SESSION_KEY => $globexOperationalDatabase->id])
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertStatus(409);
});

it('rejects a primary database selected as a operational database', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $primary = create_tenant_primary_database($acme);

    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));
    grant_operational_database_access($user, $primary);

    $this->actingAs($user, 'tenant')
        ->withSession([RequireOperationalDatabase::SESSION_KEY => $primary->id])
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertStatus(409);
});

it('rejects a operational database that is not active', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $suspended = create_operational_database($acme, [
        'name' => 'germany',
        'is_default' => false,
        'status' => DatabaseStatus::SUSPENDED,
    ]);

    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));
    grant_operational_database_access($user, $suspended);

    $this->actingAs($user, 'tenant')
        ->withSession([RequireOperationalDatabase::SESSION_KEY => $suspended->id])
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertStatus(409);
});

it('rejects a user without an explicit access grant', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);
    create_operational_database($acme);

    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertForbidden();
});

it('allows a user granted access to the selected operational database only', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $germany = create_operational_database($acme, ['name' => 'germany']);
    $france = create_operational_database($acme, ['name' => 'france', 'is_default' => false]);

    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));
    grant_operational_database_access($user, $germany);

    $this->actingAs($user, 'tenant')
        ->withSession([RequireOperationalDatabase::SESSION_KEY => $germany->id])
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertOk()
        ->assertJsonPath('validated_operational_database', $germany->id);

    $acme->promoteDefaultOperationalDatabase($france);
    $this->actingAs($user, 'tenant')
        ->withSession([RequireOperationalDatabase::SESSION_KEY => $france->id])
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertForbidden();
});

it('rejects requests once the tenant exceeds its plan size cap', function () {
    $plan = Plan::factory()->create([
        'limits_json' => [
            PlanLimit::MAX_OPERATIONAL_DATABASES->value => 5,
            PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 1,
        ],
    ]);

    $acme = create_tenant_with_domain('acme.localhost', ['plan' => $plan->id]);
    create_tenant_primary_database($acme);

    $operationalDatabase = create_operational_database($acme, ['size_bytes' => 2 * 1_048_576]);
    $file = fopen($operationalDatabase->path, 'c+b');
    ftruncate($file, 2 * 1_048_576);
    fclose($file);
    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));
    grant_operational_database_access($user, $operationalDatabase);

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertForbidden();
});

it('fails closed when the tenant has no subscription', function () {
    $acme = create_tenant_with_domain('acme.localhost', ['plan' => false]);
    create_tenant_primary_database($acme);

    $operationalDatabase = create_operational_database($acme);
    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));
    grant_operational_database_access($user, $operationalDatabase);

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertStatus(500);
});

it('rejects operational requests when the tenant has no database', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertStatus(409);
});

it('forgets a stale operational database identifier instead of trusting it', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $default = create_operational_database($acme);
    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));
    grant_operational_database_access($user, $default);

    $stale = '01ARZ3NDEKTSV4RRFFQ69G5FAV';

    $this->actingAs($user, 'tenant')
        ->withSession([RequireOperationalDatabase::SESSION_KEY => $stale])
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertOk()
        ->assertJsonPath('validated_operational_database', $default->id);

    // An old session never overrides the persisted workspace default.
    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertOk()
        ->assertJsonPath('validated_operational_database', $default->id)
        ->assertJsonPath('session_operational_database', $default->id);
});
