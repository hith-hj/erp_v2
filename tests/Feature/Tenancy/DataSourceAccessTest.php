<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 7 — EnsureDataSourceAccess (Step 7.5)
|--------------------------------------------------------------------------
*/

use App\Enums\DatabaseStatus;
use App\Http\Middleware\EnsureDataSourceAccess;
use App\Models\Central\Plan;

beforeEach(function () {
    $this->probeUri = tenancy_probe_route([
        'web',
        'tenant-host',
        'tenant-identify',
        'tenant-primary-database',
        'tenant-data-source',
    ]);
});

it('auto-selects and remembers the default operational data source', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $default = create_operational_data_source($acme);
    $user = create_tenant_user();
    grant_data_source_access($user, $default);

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertOk()
        ->assertJsonPath('validated_data_source', $default->id)
        ->assertJsonPath('session_data_source', $default->id);
});

it('honours an explicitly selected data source', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    create_operational_data_source($acme);
    $germany = create_operational_data_source($acme, ['is_default' => false, 'name' => 'germany']);

    $user = create_tenant_user();
    grant_data_source_access($user, $germany);

    $this->actingAs($user, 'tenant')
        ->withSession([EnsureDataSourceAccess::SESSION_KEY => $germany->id])
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertOk()
        ->assertJsonPath('validated_data_source', $germany->id)
        ->assertJsonPath('session_data_source', $germany->id);
});

it('rejects a data source belonging to another tenant', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $globex = create_tenant_with_domain('globex.localhost');

    create_tenant_primary_database($acme);
    $globexDataSource = create_operational_data_source($globex);

    $user = create_tenant_user();
    grant_data_source_access($user, $globexDataSource);

    $this->actingAs($user, 'tenant')
        ->withSession([EnsureDataSourceAccess::SESSION_KEY => $globexDataSource->id])
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertForbidden();
});

it('rejects a primary database selected as a data source', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $primary = create_tenant_primary_database($acme);

    $user = create_tenant_user();
    grant_data_source_access($user, $primary);

    $this->actingAs($user, 'tenant')
        ->withSession([EnsureDataSourceAccess::SESSION_KEY => $primary->id])
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertForbidden();
});

it('rejects a data source that is not active', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $suspended = create_operational_data_source($acme, [
        'name' => 'germany',
        'is_default' => false,
        'status' => DatabaseStatus::SUSPENDED,
    ]);

    $user = create_tenant_user();
    grant_data_source_access($user, $suspended);

    $this->actingAs($user, 'tenant')
        ->withSession([EnsureDataSourceAccess::SESSION_KEY => $suspended->id])
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertForbidden();
});

it('rejects a user without an explicit access grant', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);
    create_operational_data_source($acme);

    $user = create_tenant_user();

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertForbidden();
});

it('allows a user granted access to the selected data source only', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $germany = create_operational_data_source($acme, ['name' => 'germany']);
    $france = create_operational_data_source($acme, ['name' => 'france', 'is_default' => false]);

    $user = create_tenant_user();
    grant_data_source_access($user, $germany);

    $this->actingAs($user, 'tenant')
        ->withSession([EnsureDataSourceAccess::SESSION_KEY => $germany->id])
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertOk()
        ->assertJsonPath('validated_data_source', $germany->id);

    $this->actingAs($user, 'tenant')
        ->withSession([EnsureDataSourceAccess::SESSION_KEY => $france->id])
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertForbidden();
});

it('rejects requests once the tenant exceeds its plan size cap', function () {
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
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertForbidden();
});

it('fails closed when the tenant has no plan', function () {
    $acme = create_tenant_with_domain('acme.localhost', ['plan' => null]);
    create_tenant_primary_database($acme);

    $dataSource = create_operational_data_source($acme);
    $user = create_tenant_user();
    grant_data_source_access($user, $dataSource);

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertStatus(500);
});

it('serves requests without a data source when the tenant has none', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $user = create_tenant_user();

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertOk()
        ->assertJsonPath('validated_data_source', null)
        ->assertJsonPath('session_data_source', null);
});

it('forgets a stale data source identifier instead of trusting it', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    $default = create_operational_data_source($acme);
    $user = create_tenant_user();
    grant_data_source_access($user, $default);

    $stale = '01ARZ3NDEKTSV4RRFFQ69G5FAV';

    $this->actingAs($user, 'tenant')
        ->withSession([EnsureDataSourceAccess::SESSION_KEY => $stale])
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertForbidden();

    // The stale identifier has been dropped, so the next request falls back to
    // the tenant's default operational database.
    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertOk()
        ->assertJsonPath('validated_data_source', $default->id)
        ->assertJsonPath('session_data_source', $default->id);
});
