<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 7 — IdentifyTenant (Step 7.3)
|--------------------------------------------------------------------------
*/

use App\Enums\TenantStatus;
use App\Models\Central\TenantDomain;
use Illuminate\Support\Facades\DB;

it('resolves the tenant from the request host', function () {
    $acme = create_tenant_with_domain('acme.localhost', ['name' => 'ACME GmbH']);
    $Pdb = create_tenant_primary_database($acme);
    $uri = tenancy_probe_route(['tenant-host', 'tenant-identify']);

    $domainLookups = 0;
    DB::listen(function ($query) use (&$domainLookups): void {
        if ($query->connectionName === 'central' && str_contains($query->sql, 'from "tenant_domains"')) {
            $domainLookups++;
        }
    });

    $this->get('http://acme.localhost'.$uri)
        ->assertOk()
        ->assertJsonPath('tenant', $acme->id);

    expect(tenant()?->id)->toBe($acme->id)
        ->and($domainLookups)->toBe(1);
});

it('resolves tenant hosts without regard to case, port or trailing dot', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $Pdb = create_tenant_primary_database($acme);
    $uri = tenancy_probe_route(['tenant-host', 'tenant-identify']);

    $this->get('http://ACME.LocalHost:8080'.$uri)->assertJsonPath('tenant', $acme->id);
    $this->get('http://acme.localhost.'.$uri)->assertJsonPath('tenant', $acme->id);
});

it('resolves any registered domain of the tenant', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $Pdb = create_tenant_primary_database($acme);

    TenantDomain::create([
        'tenant_id' => $acme->id,
        'domain' => 'erp.acme.test',
        'is_primary' => false,
    ]);

    $uri = tenancy_probe_route(['tenant-host', 'tenant-identify']);

    $this->get('http://erp.acme.test'.$uri)->assertJsonPath('tenant', $acme->id);
});

it('returns 404 for an unknown domain', function () {
    tenancy_probe_route(['tenant-host', 'tenant-identify']);

    $this->get('http://unknown.localhost/_tenancy-probe')->assertNotFound();
});

it('returns 404 when no domain is registered at all', function () {
    tenancy_probe_route(['tenant-host', 'tenant-identify']);

    $this->get('http://acme.localhost/_tenancy-probe')->assertNotFound();
});

it('returns 403 for tenants that cannot authenticate', function (TenantStatus $status) {
    $acme = create_tenant_with_domain('acme.localhost', ['status' => $status]);
    $Pdb = create_tenant_primary_database($acme);

    tenancy_probe_route(['tenant-host', 'tenant-identify']);

    $this->get('http://acme.localhost/_tenancy-probe')->assertForbidden();
})->with([
    'provisioning' => [TenantStatus::PROVISIONING],
    'suspended' => [TenantStatus::SUSPENDED],
    'failed' => [TenantStatus::FAILED],
    'deleting' => [TenantStatus::DELETING],
    'deleted' => [TenantStatus::DELETED],
]);

it('never accepts tenant identity from request input', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $Pdb = create_tenant_primary_database($acme);

    $globex = create_tenant_with_domain('globex.localhost');
    $Pdb = create_tenant_primary_database($globex);

    $uri = tenancy_probe_route(['tenant-host', 'tenant-identify']);

    // Tenant identity offered through the query string, the route and a
    // header must all be ignored: the host wins.
    $this->get('http://acme.localhost'.$uri.'?tenant='.$globex->id.'&tenant_id='.$globex->id, [
        'X-Tenant-Id' => $globex->id,
        'X-Tenant' => $globex->id,
    ])
        ->assertOk()
        ->assertJsonPath('tenant', $acme->id);

    expect(tenant()?->id)->toBe($acme->id);
});

it('keeps two tenants on separate hosts strictly apart', function () {
    $acme = create_tenant_with_domain('acme.localhost', ['name' => 'ACME GmbH']);
    $Pdb = create_tenant_primary_database($acme);
    $globex = create_tenant_with_domain('globex.localhost', ['name' => 'Globex Inc']);
    $Pdb = create_tenant_primary_database($globex);

    $uri = tenancy_probe_route(['tenant-host', 'tenant-identify']);

    $this->get('http://acme.localhost'.$uri)->assertJsonPath('tenant', $acme->id);
    $this->get('http://globex.localhost'.$uri)->assertJsonPath('tenant', $globex->id);
});
