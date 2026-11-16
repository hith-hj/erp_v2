<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 11 — Tenant routes, controllers and views (Steps 11.1–11.6)
|--------------------------------------------------------------------------
*/

use App\Http\Middleware\RequireOperationalDatabase;
use App\Models\Central\TenantDatabase;
use App\Models\Operational\Material;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Models\Primary\User as PrimaryUser;
use App\Services\Database\TenantConnectionManager;
use Database\Seeders\Primary\RbacSeeder;

/**
 * A tenant user granted exactly the named permissions, with access to the given
 * operational database — the shape a narrowed-down role produces in production.
 *
 * @param  array<int, string>  $permissions
 */
function materials_user(string $role, array $permissions, TenantDatabase $operationalDatabase): PrimaryUser
{
    $user = create_tenant_user($role.'@acme.test');
    grant_operational_database_access($user, $operationalDatabase);

    $model = Role::firstOrCreate(['name' => $role]);
    $model->permissions()->sync(
        array_map(
            static fn (string $name) => Permission::firstOrCreate(['name' => $name])->id,
            $permissions
        )
    );
    $user->roles()->sync([$model->id]);

    return $user->fresh();
}

beforeEach(function () {
    $this->acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($this->acme);

    $this->germany = create_operational_database($this->acme, ['name' => 'germany']);
    $this->france = create_operational_database($this->acme, ['name' => 'france', 'is_default' => false]);

    $this->user = create_tenant_user();

    // Materials is permission-gated on the route (`can:materials.*`), so seed
    // the tenant's RBAC and give the user a role that holds the permission.
    $this->seed(RbacSeeder::class);
    $this->user->roles()->attach(Role::where('name', 'manager')->firstOrFail());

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

it('lists only the operational databases a database manager may select', function () {
    $this->user->permissions()->attach(Permission::where('name', 'databases.view')->firstOrFail());
    $this->actingAs($this->user, 'tenant')
        ->get('http://acme.localhost/databases')
        ->assertOk()
        ->assertSee('germany')
        ->assertSee('france');
});

it('does not list operational databases the user has no grant for', function () {
    $other = create_tenant_user('other@acme.test');
    $other->permissions()->attach(Permission::where('name', 'databases.view')->firstOrFail());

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
    $this->user->permissions()->attach(Permission::where('name', 'settings.view')->firstOrFail());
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
            'created_by_user_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV',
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
            'version' => $material->version,
            'description' => '10 mm',
        ])->assertRedirect('http://acme.localhost/materials/'.$material->id);

    expect($material->fresh()->name)->toBe('Steel Plate XL');

    $this->actingAs($this->user, 'tenant')
        ->withSession($this->session)
        ->delete('http://acme.localhost/materials/'.$material->id, ['version' => $material->fresh()->version])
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

    // Route authorisation runs before the operational-database check, so the
    // user needs the permission for the request to reach the fail-closed 409.
    $this->seed(RbacSeeder::class);
    $bareUser->roles()->attach(Role::where('name', 'manager')->firstOrFail());

    $this->actingAs($bareUser, 'tenant')
        ->get('http://bare.localhost/materials')
        ->assertStatus(409);
});

it('forbids materials without the materials permission', function () {
    $noPermission = create_tenant_user('noperm@acme.test');
    grant_operational_database_access($noPermission, $this->germany);

    // A plain authenticated user holds no `materials.*` grant at all: the route
    // (and its side-nav entry) is denied rather than merely hidden.
    $this->actingAs($noPermission, 'tenant')
        ->withSession($this->session)
        ->get('http://acme.localhost/materials')
        ->assertForbidden();
});

it('lets a read-only user list materials but not create them', function () {
    $reader = materials_user('reader', ['materials.view'], $this->germany);

    // The list renders, and the create button is not offered...
    $this->actingAs($reader, 'tenant')
        ->withSession($this->session)
        ->get('http://acme.localhost/materials')
        ->assertOk()
        ->assertDontSee('New material');

    // ...and reaching the screen by URL is refused too.
    $this->actingAs($reader, 'tenant')
        ->withSession($this->session)
        ->get('http://acme.localhost/materials/create')
        ->assertForbidden();
});

it('lets a create-only user list and create materials, because create implies view', function () {
    $clerk = materials_user('clerk', ['materials.create'], $this->germany);

    $this->actingAs($clerk, 'tenant')
        ->withSession($this->session)
        ->get('http://acme.localhost/materials')
        ->assertOk()
        ->assertSee('New material');

    $this->actingAs($clerk, 'tenant')
        ->withSession($this->session)
        ->post('http://acme.localhost/materials', [
            'name' => 'Copper Wire',
            'description' => '1.5 mm',
        ])->assertRedirect('http://acme.localhost/materials');

    expect(Material::query()->where('name', 'Copper Wire')->exists())->toBeTrue();
});

it('denies update and delete to a read-only user', function () {
    app(TenantConnectionManager::class)->initialize($this->germany);
    $material = Material::create(['name' => 'Steel Plate']);

    $reader = materials_user('reader2', ['materials.view'], $this->germany);

    // The detail screen falls back to a read-only view: no edit form, no delete.
    $this->actingAs($reader, 'tenant')
        ->withSession($this->session)
        ->get('http://acme.localhost/materials/'.$material->id)
        ->assertOk()
        ->assertSee('Steel Plate')
        ->assertDontSee('Delete material')
        ->assertDontSee('Save');

    $this->actingAs($reader, 'tenant')
        ->withSession($this->session)
        ->put('http://acme.localhost/materials/'.$material->id, ['name' => 'Hacked'])
        ->assertForbidden();

    $this->actingAs($reader, 'tenant')
        ->withSession($this->session)
        ->delete('http://acme.localhost/materials/'.$material->id)
        ->assertForbidden();

    expect($material->fresh()->name)->toBe('Steel Plate');
});

it('lets an update-only user edit but not create or delete', function () {
    app(TenantConnectionManager::class)->initialize($this->germany);
    $material = Material::create(['name' => 'Steel Plate']);

    $editor = materials_user('editor', ['materials.update'], $this->germany);

    // Update implies view; editing is available through its own tab.
    $this->actingAs($editor, 'tenant')
        ->withSession($this->session)
        ->get('http://acme.localhost/materials/'.$material->id)
        ->assertOk()
        ->assertSee('Edit material')
        ->assertDontSee('Save changes')
        ->assertDontSee('Record maintenance');

    $this->actingAs($editor, 'tenant')
        ->withSession($this->session)
        ->get('http://acme.localhost/materials/'.$material->id.'?tab=edit')
        ->assertOk()
        ->assertSee('Save changes')
        ->assertDontSee('Archive material');

    $this->actingAs($editor, 'tenant')
        ->withSession($this->session)
        ->get('http://acme.localhost/materials/'.$material->id.'?tab=maintenance')
        ->assertOk()
        ->assertDontSee('Archive material');

    $this->actingAs($editor, 'tenant')
        ->withSession($this->session)
        ->put('http://acme.localhost/materials/'.$material->id, ['name' => 'Steel Plate XL', 'version' => $material->version])
        ->assertRedirect('http://acme.localhost/materials/'.$material->id);

    // No create, no delete.
    $this->actingAs($editor, 'tenant')
        ->withSession($this->session)
        ->post('http://acme.localhost/materials', ['name' => 'Copper Wire'])
        ->assertForbidden();

    $this->actingAs($editor, 'tenant')
        ->withSession($this->session)
        ->delete('http://acme.localhost/materials/'.$material->id)
        ->assertForbidden();

    expect($material->fresh()->name)->toBe('Steel Plate XL');
});

it('is not reachable from the central host', function () {
    $this->actingAs($this->user, 'tenant')
        ->withSession($this->session)
        ->get('http://'.central_host().'/materials')
        ->assertNotFound();
});
