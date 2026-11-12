<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| EnsureFeature middleware — features gate routes
|--------------------------------------------------------------------------
|
| `feature:reporting.export` decides, per request, whether the tenant's
| *resolved* plan entitles it to the route. Every test here is really asking:
| does the gate read the resolved plan (template + overrides + extensions) and
| does it fail closed when it cannot decide?
|
*/

use App\Models\Central\Plan;
use App\Services\Plans\SubscriptionManager;

beforeEach(function () {
    config(['features' => [
        'reporting.export' => ['name' => 'Export reports', 'description' => 'Test capability'],
        'api.access' => ['name' => 'API access', 'description' => 'Test capability'],
    ]]);

    $this->probeUri = tenancy_probe_route([
        'web',
        'tenant-host',
        'tenant-identify',
        'tenant-primary-database',
        'feature:reporting.export',
    ]);
});

it('serves a route whose feature the template grants', function () {
    $plan = Plan::factory()->create([
        'features_json' => ['reporting.export' => ['enabled' => true]],
    ]);

    $acme = create_tenant_with_domain('acme.localhost', ['plan' => $plan]);
    create_tenant_primary_database($acme);
    $user = create_tenant_user();

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertOk()
        ->assertJsonPath('tenant', $acme->id);
});

it('forbids a route whose feature the plan does not grant', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);
    $user = create_tenant_user();

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertForbidden();
});

it('opens the route for a feature granted as a live extension', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);
    $user = create_tenant_user();

    // The tenant stays on its plan; the capability is granted on top of it.
    app(SubscriptionManager::class)->extendFeature($acme, 'reporting.export');

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertOk();
});

it('closes the route when the subscription opts out of the feature', function () {
    $plan = Plan::factory()->create([
        'features_json' => ['reporting.export' => ['enabled' => true]],
    ]);

    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);
    $user = create_tenant_user();

    // Negotiated off: the subscription is rebound with the feature disabled.
    app(SubscriptionManager::class)->assign(
        $acme,
        $plan,
        featureOverrides: ['reporting.export' => false],
    );

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertForbidden();
});

it('fails closed for an unsubscribed tenant', function () {
    $acme = create_tenant_with_domain('acme.localhost', ['plan' => false]);
    create_tenant_primary_database($acme);
    $user = create_tenant_user();

    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$this->probeUri)
        ->assertForbidden();
});

it('requires every listed feature', function () {
    $plan = Plan::factory()->create([
        'features_json' => ['reporting.export' => ['enabled' => true]],
    ]);

    $acme = create_tenant_with_domain('acme.localhost', ['plan' => $plan]);
    create_tenant_primary_database($acme);
    $user = create_tenant_user();

    $uri = tenancy_probe_route([
        'web',
        'tenant-host',
        'tenant-identify',
        'tenant-primary-database',
        'feature:reporting.export,api.access',
    ], '/_tenancy-feature-all');

    // One of the two is missing, so the conjunction is not met.
    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$uri)
        ->assertForbidden();
});

it('refuses a misconfigured route that names no feature', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);
    $user = create_tenant_user();

    $uri = tenancy_probe_route([
        'web',
        'tenant-host',
        'tenant-identify',
        'tenant-primary-database',
        'feature',
    ], '/_tenancy-feature-none');

    // A gate with no requirement is a server-side fault, not an open door.
    $this->actingAs($user, 'tenant')
        ->get('http://acme.localhost'.$uri)
        ->assertStatus(500);
});
