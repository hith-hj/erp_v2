<?php

declare(strict_types=1);

use App\Enums\DatabaseStatus;
/*
|--------------------------------------------------------------------------
| Phase 7 — InitializePrimaryDatabase (Step 7.4)
|--------------------------------------------------------------------------
*/

use App\Http\Middleware\IdentifyTenant;
use Illuminate\Support\Facades\Route;

it('configures the primary connection from the resolved tenant registry', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $primary = create_tenant_primary_database($acme);

    $uri = tenancy_probe_route(['tenant-host', 'tenant-identify', 'tenant-primary-database']);

    $this->get('http://acme.localhost'.$uri)
        ->assertOk()
        ->assertJsonPath('tenant', $acme->id)
        ->assertJsonPath('primary_database', $primary->path);
});

it('points two tenants at their own primary databases', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $globex = create_tenant_with_domain('globex.localhost');

    $acmePrimary = create_tenant_primary_database($acme);
    $globexPrimary = create_tenant_primary_database($globex);

    $uri = tenancy_probe_route(['tenant-host', 'tenant-identify', 'tenant-primary-database']);

    $this->get('http://acme.localhost'.$uri)->assertJsonPath('primary_database', $acmePrimary->path);
    $this->get('http://globex.localhost'.$uri)->assertJsonPath('primary_database', $globexPrimary->path);

    expect($acmePrimary->path)->not->toBe($globexPrimary->path);
});

it('serves tenant users from the tenant primary database', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    create_tenant_user('admin@acme.test');

    Route::middleware(['tenant-host', 'tenant-identify', 'tenant-primary-database'])
        ->get('/_primary-users', fn () => response()->json([
            'users' => App\Models\Primary\User::query()->pluck('email')->all(),
        ]));

    $this->get('http://acme.localhost/_primary-users')
        ->assertOk()
        ->assertJsonPath('users', ['admin@acme.test']);
});

it('fails closed with 503 when the tenant has no primary database', function () {
    create_tenant_with_domain('acme.localhost');
    tenancy_probe_route(['tenant-host', 'tenant-identify', 'tenant-primary-database']);

    $this->get('http://acme.localhost/_tenancy-probe')->assertStatus(503);
});

it('fails closed with 503 when the primary database is not active', function () {
    $acme = create_tenant_with_domain('acme.localhost');

    create_tenant_sqlite_database($acme, App\Enums\DatabaseType::PRIMARY, [
        'status' => DatabaseStatus::PROVISIONING,
    ]);

    tenancy_probe_route(['tenant-host', 'tenant-identify', 'tenant-primary-database']);

    $this->get('http://acme.localhost/_tenancy-probe')->assertStatus(503);
});

it('fails closed when it runs before tenant identification', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    tenancy_probe_route(['tenant-host', 'tenant-primary-database']);

    $this->get('http://acme.localhost/_tenancy-probe')->assertStatus(503);

    expect(IdentifyTenant::tenantFrom(request()))->toBeNull();
});
