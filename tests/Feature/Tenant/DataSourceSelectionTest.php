<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 10 — Operational data-source selection (Step 10.1 / Spec §16)
|--------------------------------------------------------------------------
*/

use App\Enums\DatabaseStatus;
use App\Http\Middleware\EnsureDataSourceAccess;
use App\Models\Central\Plan;

beforeEach(function () {
    $this->selectUri = 'http://acme.localhost/databases/select';
});

it('selects an operational data source the user has been granted', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $default = create_operational_data_source($acme);
    $germany = create_operational_data_source($acme, ['name' => 'germany', 'is_default' => false]);

    $user = create_tenant_user();
    grant_data_source_access($user, $default);
    grant_data_source_access($user, $germany);

    $this->actingAs($user, 'tenant')
        ->post($this->selectUri, ['database' => $germany->id])
        ->assertRedirect('http://acme.localhost/databases');

    // Only the safe ULID is remembered — never credentials (Spec §16, §27).
    expect(session(EnsureDataSourceAccess::SESSION_KEY))->toBe($germany->id);
});

it('switches the operational connection on the next request', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $germany = create_operational_data_source($acme, ['name' => 'germany']);
    $france = create_operational_data_source($acme, ['name' => 'france', 'is_default' => false]);

    $user = create_tenant_user();
    grant_data_source_access($user, $germany);
    grant_data_source_access($user, $france);

    $probe = tenancy_probe_route([
        'web',
        'tenant-host',
        'tenant-identify',
        'tenant-primary-database',
        'tenant-data-source',
        'tenant-operational-database',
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
        ->assertJsonPath('data_source', $france->id)
        ->assertJsonPath('operational_database', $france->path);
});

it('rejects a data source belonging to another tenant', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $globex = create_tenant_with_domain('globex.localhost');

    create_tenant_primary_database($acme);
    $globexDataSource = create_operational_data_source($globex);

    $user = create_tenant_user();
    grant_data_source_access($user, $globexDataSource);

    $this->actingAs($user, 'tenant')
        ->post($this->selectUri, ['database' => $globexDataSource->id])
        ->assertNotFound();

    expect(session(EnsureDataSourceAccess::SESSION_KEY))->toBeNull();
});

it('rejects a database that is not operational', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $primary = create_tenant_primary_database($acme);

    $user = create_tenant_user();
    grant_data_source_access($user, $primary);

    $this->actingAs($user, 'tenant')
        ->post($this->selectUri, ['database' => $primary->id])
        ->assertNotFound();
});

it('rejects a data source that is not active', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $suspended = create_operational_data_source($acme, [
        'name' => 'germany',
        'status' => DatabaseStatus::SUSPENDED,
    ]);

    $user = create_tenant_user();
    grant_data_source_access($user, $suspended);

    $this->actingAs($user, 'tenant')
        ->post($this->selectUri, ['database' => $suspended->id])
        ->assertNotFound();
});

it('refuses a data source the user has no grant for', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $germany = create_operational_data_source($acme, ['name' => 'germany']);
    $france = create_operational_data_source($acme, ['name' => 'france', 'is_default' => false]);

    // The user may only open Germany.
    $user = create_tenant_user();
    grant_data_source_access($user, $germany);

    $this->actingAs($user, 'tenant')
        ->post($this->selectUri, ['database' => $france->id])
        ->assertForbidden();

    expect(session(EnsureDataSourceAccess::SESSION_KEY))->toBeNull();

    // The granted data source still works.
    $this->actingAs($user, 'tenant')
        ->post($this->selectUri, ['database' => $germany->id])
        ->assertRedirect('http://acme.localhost/databases');
});

it('refuses selection once the tenant exceeds its plan size cap', function () {
    $plan = Plan::factory()->create([
        'max_operational_databases' => 5,
        'max_total_database_size_mb' => 1,
    ]);

    $acme = create_tenant_with_domain('acme.localhost', ['plan' => $plan->id]);
    create_tenant_primary_database($acme);

    $dataSource = create_operational_data_source($acme, ['size_bytes' => 2 * 1_048_576]);
    $user = create_tenant_user();
    grant_data_source_access($user, $dataSource);

    $this->actingAs($user, 'tenant')
        ->post($this->selectUri, ['database' => $dataSource->id])
        ->assertForbidden();
});

it('fails closed when the tenant has no plan', function () {
    $acme = create_tenant_with_domain('acme.localhost', ['plan' => null]);
    create_tenant_primary_database($acme);

    $dataSource = create_operational_data_source($acme);
    $user = create_tenant_user();
    grant_data_source_access($user, $dataSource);

    $this->actingAs($user, 'tenant')
        ->post($this->selectUri, ['database' => $dataSource->id])
        ->assertStatus(500);
});

it('requires a valid identifier', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $dataSource = create_operational_data_source($acme);
    $user = create_tenant_user();
    grant_data_source_access($user, $dataSource);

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
    $dataSource = create_operational_data_source($acme);

    $response = $this->post($this->selectUri, ['database' => $dataSource->id]);

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('/login');
});

it('is not reachable from the central host', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);
    $dataSource = create_operational_data_source($acme);
    $user = create_tenant_user();
    grant_data_source_access($user, $dataSource);

    $this->actingAs($user, 'tenant')
        ->post('http://'.central_host().'/databases/select', ['database' => $dataSource->id])
        ->assertNotFound();
});
