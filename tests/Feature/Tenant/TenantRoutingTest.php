<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 11 — Tenant routes, controllers and views (Steps 11.1–11.6)
|--------------------------------------------------------------------------
*/

use App\Http\Middleware\RequireOperationalDatabase;
use App\Models\Operational\Material;
use App\Services\Database\TenantConnectionManager;

beforeEach(function () {
    $this->acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($this->acme);

    $this->germany = create_operational_database($this->acme, ['name' => 'germany']);
    $this->france = create_operational_database($this->acme, ['name' => 'france', 'is_default' => false]);

    $this->user = create_tenant_user();

    grant_operational_database_access($this->user, $this->germany);
    grant_operational_database_access($this->user, $this->france);

    $this->session = [RequireOperationalDatabase::SESSION_KEY => $this->germany->id];
});

it('serves the tenant login form', function () {
    $this->get('http://acme.localhost/login')
        ->assertOk()
        ->assertSee('Sign in')
        ->assertSee($this->acme->name);
});

it('uses the central connection for tenant sessions before tenant authentication', function () {
    $response = $this->get('http://acme.localhost/login');

    $response->assertOk();

    expect(config('session.table'))->toBe('tenant_sessions')
        ->and(config('session.connection'))->toBe('central')
        ->and(config('database.connections.primary.driver'))->toBe('sqlite');
});

it('authenticates a tenant user through the login form', function () {
    $this->post('http://acme.localhost/login', [
        'email' => $this->user->email,
        'password' => 'password',
    ])->assertRedirect('http://acme.localhost/dashboard');

    $this->assertAuthenticatedAs($this->user->fresh(), 'tenant');

    $this->get('http://acme.localhost/dashboard')
        ->assertOk()
        ->assertSee($this->acme->name)
        ->assertSee('Accessible operational databases');
});

it('rejects invalid tenant credentials', function () {
    $this->post('http://acme.localhost/login', [
        'email' => $this->user->email,
        'password' => 'not-the-password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest('tenant');
});

it('guards tenant screens behind tenant authentication', function () {
    $response = $this->get('http://acme.localhost/dashboard');

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('/login');
});

it('lists only the operational databases the user may select', function () {
    $this->actingAs($this->user, 'tenant')
        ->get('http://acme.localhost/databases')
        ->assertOk()
        ->assertSee('germany')
        ->assertSee('france');
});

it('does not list operational databases the user has no grant for', function () {
    $other = create_tenant_user('other@acme.test');

    $this->actingAs($other, 'tenant')
        ->get('http://acme.localhost/databases')
        ->assertOk()
        ->assertDontSee('germany')
        ->assertDontSee('france')
        ->assertSee('No operational databases have been granted');
});

it('logs a tenant user out', function () {
    $this->actingAs($this->user, 'tenant')
        ->post('http://acme.localhost/logout')
        ->assertRedirect('http://acme.localhost/login');

    $this->assertGuest('tenant');
});

it('shows the profile and settings screens', function () {
    $this->actingAs($this->user, 'tenant')
        ->get('http://acme.localhost/profile')
        ->assertOk()
        ->assertSee($this->user->email);

    $this->actingAs($this->user, 'tenant')
        ->get('http://acme.localhost/settings')
        ->assertOk()
        ->assertSee('Settings');
});

it('lists the materials of the selected operational database', function () {
    app(TenantConnectionManager::class)->initialize($this->germany);
    Material::create(['name' => 'Steel Plate', 'description' => '5 mm']);

    $this->actingAs($this->user, 'tenant')
        ->withSession($this->session)
        ->get('http://acme.localhost/materials')
        ->assertOk()
        ->assertSee('Steel Plate')
        ->assertSee($this->germany->name);
});

it('only reads materials from the selected operational database', function () {
    app(TenantConnectionManager::class)->initialize($this->france);
    Material::create(['name' => 'French Copper']);

    // The session selects Germany, which holds nothing.
    $this->actingAs($this->user, 'tenant')
        ->withSession([RequireOperationalDatabase::SESSION_KEY => $this->germany->id])
        ->get('http://acme.localhost/materials')
        ->assertOk()
        ->assertDontSee('French Copper');
});

it('creates a material through the UI', function () {
    $this->actingAs($this->user, 'tenant')
        ->withSession($this->session)
        ->get('http://acme.localhost/materials/create')
        ->assertOk()
        ->assertSee('New material');

    $this->actingAs($this->user, 'tenant')
        ->withSession($this->session)
        ->post('http://acme.localhost/materials', [
            'name' => 'Copper Wire',
            'description' => '1.5 mm',
        ])->assertRedirect('http://acme.localhost/materials');

    $material = Material::query()->where('name', 'Copper Wire')->firstOrFail();

    expect($material->description)->toBe('1.5 mm')
        ->and($material->created_by_user_id)->toBe($this->user->id);
});

it('validates material input', function () {
    $this->actingAs($this->user, 'tenant')
        ->withSession($this->session)
        ->post('http://acme.localhost/materials', ['name' => ''])
        ->assertSessionHasErrors('name');

    expect(Material::query()->count())->toBe(0);
});

it('shows, updates and deletes a material', function () {
    app(TenantConnectionManager::class)->initialize($this->germany);
    $material = Material::create(['name' => 'Steel Plate']);

    $this->actingAs($this->user, 'tenant')
        ->withSession($this->session)
        ->get('http://acme.localhost/materials/'.$material->id)
        ->assertOk()
        ->assertSee('Steel Plate');

    $this->actingAs($this->user, 'tenant')
        ->withSession($this->session)
        ->put('http://acme.localhost/materials/'.$material->id, [
            'name' => 'Steel Plate XL',
            'description' => '10 mm',
        ])->assertRedirect('http://acme.localhost/materials/'.$material->id);

    expect($material->fresh()->name)->toBe('Steel Plate XL');

    $this->actingAs($this->user, 'tenant')
        ->withSession($this->session)
        ->delete('http://acme.localhost/materials/'.$material->id)
        ->assertRedirect('http://acme.localhost/materials');

    expect(Material::query()->count())->toBe(0);
});

it('returns 404 for a material that does not exist', function () {
    $this->actingAs($this->user, 'tenant')
        ->withSession($this->session)
        ->get('http://acme.localhost/materials/01ARZ3NDEKTSV4RRFFQ69G5FAV')
        ->assertNotFound();
});

it('fails closed on materials when the tenant has no operational database', function () {
    $bare = create_tenant_with_domain('bare.localhost');
    create_tenant_primary_database($bare);
    $bareUser = create_tenant_user('admin@bare.test');

    $this->actingAs($bareUser, 'tenant')
        ->get('http://bare.localhost/materials')
        ->assertStatus(409);
});

it('is not reachable from the central host', function () {
    $this->actingAs($this->user, 'tenant')
        ->withSession($this->session)
        ->get('http://'.central_host().'/materials')
        ->assertNotFound();
});
