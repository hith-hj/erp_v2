<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 11 — Central routes, controllers and views (Steps 11.1–11.6)
|--------------------------------------------------------------------------
*/

use App\Enums\DatabaseStatus;
use App\Enums\PlanLimit;
use App\Enums\TenantStatus;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;

beforeEach(function () {
    $this->admin = create_central_user();
    $this->baseUrl = 'http://'.central_host();
});

it('serves the central login form', function () {
    $this->get($this->baseUrl.'/login')
        ->assertOk()
        ->assertSee('Central sign in');
});

it('authenticates a central user through the login form', function () {
    $this->post($this->baseUrl.'/login', [
        'email' => $this->admin->email,
        'password' => 'password',
    ])->assertRedirect($this->baseUrl.'/dashboard');

    $this->assertAuthenticatedAs($this->admin->fresh(), 'central');

    $this->get($this->baseUrl.'/dashboard')
        ->assertOk()
        ->assertSee('Platform overview');
});

it('rejects invalid central credentials', function () {
    $this->post($this->baseUrl.'/login', [
        'email' => $this->admin->email,
        'password' => 'wrong-password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest('central');
});

it('guards central screens behind central authentication', function () {
    $response = $this->get($this->baseUrl.'/dashboard');

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('/login');

    $this->get($this->baseUrl.'/tenants')->assertRedirect();
});

it('serves the central landing page at the root', function () {
    $this->actingAs($this->admin, 'central')
        ->get($this->baseUrl.'/')
        ->assertOk()->assertSee('A clear view across your organizations.');
});

it('lists tenants on the central index', function () {
    $acme = create_tenant_with_domain('acme.localhost', ['name' => 'ACME GmbH']);

    $this->actingAs($this->admin, 'central')
        ->get($this->baseUrl.'/tenants')
        ->assertOk()
        ->assertSee('ACME GmbH')
        ->assertSee($acme->status->value);
});

it('shows a tenant with its domains, databases and plan usage', function () {
    $plan = Plan::factory()->create([
        'limits_json' => [
            PlanLimit::MAX_OPERATIONAL_DATABASES->value => 3,
            PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 250,
        ],
    ]);

    $tenant = create_tenant_with_domain('acme.localhost', ['name' => 'ACME GmbH', 'plan' => $plan->id]);
    create_tenant_primary_database($tenant);
    create_operational_database($tenant, ['size_bytes' => 2 * 1_048_576]);

    $this->actingAs($this->admin, 'central')
        ->get($this->baseUrl.'/tenants/'.$tenant->id)
        ->assertOk()
        ->assertSee('ACME GmbH')
        ->assertSee('acme.localhost')
        ->assertSee($plan->name)
        ->assertSee('250 MB')
        ->assertSee('2.000 MB');
});

it('provisions a tenant from the central UI', function () {
    $plan = Plan::factory()->create([
        'limits_json' => [
            PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2,
            PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 100,
        ],
    ]);

    $response = $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants', [
            'name' => 'ACME GmbH',
            'domain' => 'ACME.Localhost',
            'admin_email' => 'admin@acme.test',
            'admin_password' => 'super-secret-password',
            'plan' => $plan->id,
            'driver' => 'sqlite',
        ]);

    $tenant = Tenant::query()->sole();

    $response->assertRedirect($this->baseUrl.'/tenants/'.$tenant->id);

    expect($tenant->name)->toBe('ACME GmbH')
        ->and($tenant->status)->toBe(TenantStatus::ACTIVE)
        ->and($tenant->domains()->where('domain', 'acme.localhost')->exists())->toBeTrue()
        ->and($tenant->databases()->where('type', 'primary')->count())->toBe(1)
        ->and($tenant->databases()->where('type', 'operational')->count())->toBe(1)
        ->and($tenant->databases()->where('type', 'operational')->sole()->is_default)->toBeTrue();
});

it('reports provisioning failures instead of a 500', function () {
    // Plan that permits no operational database at all: provisioning must abort.
    $plan = Plan::factory()->create([
        'limits_json' => [
            PlanLimit::MAX_OPERATIONAL_DATABASES->value => 0,
            PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 100,
        ],
    ]);

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants', [
            'name' => 'Broken GmbH',
            'domain' => 'broken.localhost',
            'admin_email' => 'admin@broken.test',
            'admin_password' => 'super-secret-password',
            'plan' => $plan->id,
            'driver' => 'sqlite',
        ])->assertSessionHasErrors('provisioning');

    expect(Tenant::query()->sole()->status)->toBe(TenantStatus::FAILED);
});

it('lists a tenant database registry through the central UI', function () {
    $tenant = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($tenant);
    create_operational_database($tenant, ['name' => 'germany']);

    $this->actingAs($this->admin, 'central')
        ->get($this->baseUrl.'/tenants/'.$tenant->id.'/databases')
        ->assertOk()
        ->assertSee('primary')
        ->assertSee('germany');
});

it('adds an operational database to a tenant through the central UI', function () {
    $tenant = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($tenant);

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/databases', [
            'driver' => 'sqlite',
            'name' => 'germany',
        ])->assertRedirect($this->baseUrl.'/tenants/'.$tenant->id.'/databases');

    $database = $tenant->databases()->where('name', 'germany')->firstOrFail();

    expect($database->status)->toBe(DatabaseStatus::ACTIVE)
        ->and($database->type->value)->toBe('operational')
        ->and($database->is_default)->toBeFalse()
        ->and($database->path)->not->toBeNull()
        ->and(file_exists($database->path))->toBeTrue();
});

it('keeps at most one default operational database per tenant', function () {
    $tenant = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($tenant);

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/databases', [
            'driver' => 'sqlite',
            'name' => 'germany',
            'is_default' => '1',
        ]);

    $germany = $tenant->databases()->where('name', 'germany')->firstOrFail();
    expect($germany->is_default)->toBeTrue();

    // Making a second database default demotes the first one.
    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/databases', [
            'driver' => 'sqlite',
            'name' => 'france',
            'is_default' => '1',
        ]);

    expect($tenant->databases()->where('name', 'france')->sole()->is_default)->toBeTrue()
        ->and($germany->fresh()->is_default)->toBeFalse()
        ->and($tenant->activeOperationalDatabases()->where('is_default', true)->count())->toBe(1);
});

it('refuses to add a database beyond the plan cap', function () {
    $plan = Plan::factory()->create([
        'limits_json' => [
            PlanLimit::MAX_OPERATIONAL_DATABASES->value => 1,
            PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 100,
        ],
    ]);

    $tenant = create_tenant_with_domain('acme.localhost', ['plan' => $plan->id]);
    create_tenant_primary_database($tenant);
    create_operational_database($tenant, ['name' => 'germany']);

    $before = $tenant->databases()->count();

    $this->actingAs($this->admin, 'central')
        ->post($this->baseUrl.'/tenants/'.$tenant->id.'/databases', [
            'driver' => 'sqlite',
            'name' => 'france',
        ])->assertSessionHasErrors('driver');

    // Fail closed: nothing was created.
    expect($tenant->databases()->count())->toBe($before);
});

it('reopens the tenant creation dialog after validation fails', function () {
    $this->actingAs($this->admin, 'central')
        ->from($this->baseUrl.'/tenants')
        ->post($this->baseUrl.'/tenants', ['name' => 'Keep this name'])
        ->assertRedirect($this->baseUrl.'/tenants')->assertSessionHasErrors();
    $this->get($this->baseUrl.'/tenants')->assertOk()
        ->assertSee('open: true', false)
        ->assertSee('Keep this name')
        ->assertSee('<dialog', false)
        ->assertSee('showModal()', false);
});

it('checks domain availability using the configured suffix', function () {
    config(['tenancy.tenant_domain_suffix' => 'example.test']);
    create_tenant_with_domain('taken.example.test');

    $this->actingAs($this->admin, 'central')
        ->getJson($this->baseUrl.'/tenants/domain-availability?domain=Fresh')
        ->assertOk()->assertJson(['domain' => 'fresh.example.test', 'available' => true]);

    foreach (['taken', 'TAKEN.example.test', 'bad.other.test', '-invalid', 'nested.name'] as $domain) {
        $this->getJson($this->baseUrl.'/tenants/domain-availability?'.http_build_query(['domain' => $domain]))
            ->assertUnprocessable()->assertJsonValidationErrors('domain');
    }
});

it('rejects duplicate and foreign domains before provisioning', function () {
    config(['tenancy.tenant_domain_suffix' => 'localhost']);
    create_tenant_with_domain('taken.localhost');
    $this->actingAs($this->admin, 'central');

    foreach (['taken', 'TAKEN.localhost', 'wrong.example.test', central_host(), config('tenancy.platform_host')] as $domain) {
        $this->post($this->baseUrl.'/tenants', [
            'name' => 'New tenant', 'domain' => $domain,
            'admin_email' => 'admin@example.test', 'admin_password' => 'super-secret-password',
        ])->assertSessionHasErrors('domain');
    }

    expect(Tenant::query()->count())->toBe(1);
});

it('requires central authentication to check domain availability', function () {
    $this->getJson($this->baseUrl.'/tenants/domain-availability?domain=fresh')->assertUnauthorized();
});
