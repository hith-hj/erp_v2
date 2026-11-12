<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 10 — Operational operational database selection (Step 10.1 / Spec §16)
|--------------------------------------------------------------------------
*/

use App\Enums\DatabaseStatus;
use App\Enums\PlanLimit;
use App\Http\Middleware\RequireOperationalDatabase;
use App\Models\Central\Plan;

beforeEach(function () {
    $this->selectUri = 'http://acme.localhost/databases/select';
});

it('selects an operational database the user has been granted', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $default = create_operational_database($acme);
    $germany = create_operational_database($acme, ['name' => 'germany', 'is_default' => false]);

    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));
    grant_operational_database_access($user, $default);
    grant_operational_database_access($user, $germany);

    $this->actingAs($user, 'tenant')
        ->post($this->selectUri, ['database' => $germany->id])
        ->assertRedirect('http://acme.localhost/databases');

    // Only the safe ULID is remembered — never credentials (Spec §16, §27).
    expect(session(RequireOperationalDatabase::SESSION_KEY))->toBe($germany->id);
});

it('switches the operational connection on the next request', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $germany = create_operational_database($acme, ['name' => 'germany']);
    $france = create_operational_database($acme, ['name' => 'france', 'is_default' => false]);

    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));
    grant_operational_database_access($user, $germany);
    grant_operational_database_access($user, $france);

    $probe = tenancy_probe_route([
        'web',
        'tenant-host',
        'tenant-identify',
        'tenant-primary-database',
        'require-operational-database',
        'open-operational-database',
    ]);

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$probe)
        ->assertOk()
        ->assertJsonPath('operational_database', $germany->path);

    $this->actingAs($user, 'tenant')
        ->post($this->selectUri, ['database' => $france->id])
        ->assertRedirect('http://acme.localhost/databases');

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$probe)
        ->assertOk()
        ->assertJsonPath('resolved_operational_database', $france->id)
        ->assertJsonPath('operational_database', $france->path);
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
        ->post($this->selectUri, ['database' => $globexOperationalDatabase->id])
        ->assertNotFound();

    expect(session(RequireOperationalDatabase::SESSION_KEY))->toBeNull();
});

it('rejects a database that is not operational', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $primary = create_tenant_primary_database($acme);

    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));
    grant_operational_database_access($user, $primary);

    $this->actingAs($user, 'tenant')
        ->post($this->selectUri, ['database' => $primary->id])
        ->assertNotFound();
});

it('rejects a operational database that is not active', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $suspended = create_operational_database($acme, [
        'name' => 'germany',
        'status' => DatabaseStatus::SUSPENDED,
    ]);

    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));
    grant_operational_database_access($user, $suspended);

    $this->actingAs($user, 'tenant')
        ->post($this->selectUri, ['database' => $suspended->id])
        ->assertNotFound();
});

it('refuses a operational database the user has no grant for', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $germany = create_operational_database($acme, ['name' => 'germany']);
    $france = create_operational_database($acme, ['name' => 'france', 'is_default' => false]);

    // The user may only open Germany.
    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));
    grant_operational_database_access($user, $germany);

    $this->actingAs($user, 'tenant')
        ->post($this->selectUri, ['database' => $france->id])
        ->assertForbidden();

    expect(session(RequireOperationalDatabase::SESSION_KEY))->toBeNull();

    // The granted operational database still works.
    $this->actingAs($user, 'tenant')
        ->post($this->selectUri, ['database' => $germany->id])
        ->assertRedirect('http://acme.localhost/databases');
});

it('refuses selection once the tenant exceeds its plan size cap', function () {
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
        ->post($this->selectUri, ['database' => $operationalDatabase->id])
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
        ->post($this->selectUri, ['database' => $operationalDatabase->id])
        ->assertStatus(500);
});

it('requires a valid identifier', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $operationalDatabase = create_operational_database($acme);
    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));
    grant_operational_database_access($user, $operationalDatabase);

    $this->actingAs($user, 'tenant')
        ->post($this->selectUri, [])
        ->assertSessionHasErrors('database');

    $this->actingAs($user, 'tenant')
        ->post($this->selectUri, ['database' => 'not-a-ulid'])
        ->assertNotFound();
});

it('sends guests to the login screen', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);
    $operationalDatabase = create_operational_database($acme);

    $response = $this->post($this->selectUri, ['database' => $operationalDatabase->id]);

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('/login');
});

it('is not reachable from the central host', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);
    $operationalDatabase = create_operational_database($acme);
    $user = create_tenant_user();
    $user->roles()->attach(App\Models\Primary\Role::firstOrCreate(['name' => 'admin']));
    grant_operational_database_access($user, $operationalDatabase);

    $this->actingAs($user, 'tenant')
        ->post('http://'.central_host().'/databases/select', ['database' => $operationalDatabase->id])
        ->assertNotFound();
});
