<?php

declare(strict_types=1);

use App\Enums\DatabaseStatus;
use App\Http\Middleware\RequireOperationalDatabase;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use Database\Seeders\Primary\RbacSeeder;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($this->tenant);
    $this->default = create_operational_database($this->tenant, ['name' => 'Current operations']);
    $this->other = create_operational_database($this->tenant, ['name' => 'Other operations', 'is_default' => false]);
    $this->seed(RbacSeeder::class);
    $this->user = create_tenant_user();
    $this->user->roles()->attach(fixture_role('manager', ['materials.*']));
    grant_operational_database_access($this->user, $this->default);
    grant_operational_database_access($this->user, $this->other);
    $this->actingAs($this->user, 'tenant');
    $this->probe = 'http://acme.localhost'.tenancy_probe_route([
        'web', 'tenant-host', 'tenant-identify', 'tenant-primary-database',
        'require-operational-database', 'open-operational-database',
    ]);
});

it('allows employees to connect but denies database selection and management', function () {
    $this->get('http://acme.localhost/databases')->assertForbidden();
    $this->get('http://acme.localhost/databases/manage')->assertForbidden();
    $this->post('http://acme.localhost/databases/select', ['database' => $this->other->id])->assertForbidden();
    $this->post('http://acme.localhost/databases', ['driver' => 'sqlite'])->assertForbidden();
    $this->get($this->probe)->assertOk()->assertJsonPath('resolved_operational_database', $this->default->id);
    $this->get('http://acme.localhost/dashboard')->assertOk()->assertSee('Current operations')
        ->assertDontSee('Other operations')->assertDontSee('Choose operational database')
        ->assertDontSee('View all databases')->assertSee('Browse and maintain records in your selected database.')
        ->assertSee('title="Active database: Current operations"', false)->assertSee('aria-label="Account menu"', false);
    $this->get('http://acme.localhost/materials')->assertOk()->assertSee('title="Active database: Current operations"', false)
        ->assertSee('x-bind:inert="mobileNav && !drawerOpen"', false);
    expect(Gate::forUser($this->user)->allows('databases.create'))->toBeFalse();
});

it('ignores an old personal selection and follows changes to the workspace default', function () {
    $this->withSession([RequireOperationalDatabase::SESSION_KEY => $this->other->id])->get($this->probe)
        ->assertOk()->assertJsonPath('resolved_operational_database', $this->default->id);
    $this->tenant->promoteDefaultOperationalDatabase($this->other);
    $this->get($this->probe)->assertOk()->assertJsonPath('resolved_operational_database', $this->other->id);
});

it('does not fall back to another grant when the active default is unavailable or not granted', function () {
    $this->user->databases()->where('tenant_database_id', $this->default->id)->delete();
    $this->get('http://acme.localhost/dashboard')->assertOk()
        ->assertSee('No accessible active database')->assertDontSee('Current operations');
    $this->get($this->probe)->assertForbidden()->assertSessionMissing(RequireOperationalDatabase::SESSION_KEY);
    grant_operational_database_access($this->user, $this->default);
    $this->default->update(['status' => DatabaseStatus::SUSPENDED]);
    $this->get($this->probe)->assertStatus(409)->assertSessionMissing(RequireOperationalDatabase::SESSION_KEY);
});

it('allows a delegated database management role to manage and select only granted active databases', function (array $permissions) {
    $role = Role::firstOrCreate(['name' => 'database-manager']);
    $role->permissions()->attach(Permission::whereIn('name', $permissions)->pluck('id'));
    $this->user->roles()->attach($role);
    $this->get('http://acme.localhost/databases/manage')->assertOk();
    $this->post('http://acme.localhost/databases/select', ['database' => $this->other->id])->assertRedirect();
    $this->get($this->probe)->assertOk()->assertJsonPath('resolved_operational_database', $this->other->id);
    $this->user->databases()->where('tenant_database_id', $this->other->id)->delete();
    $this->post('http://acme.localhost/databases/select', ['database' => $this->other->id])->assertForbidden();
})->with(['wildcard' => [['databases.*']], 'granular' => [['databases.manage-access', 'databases.select']]]);

it('keeps the workspace selection after the selecting manager loses management permission', function () {
    $permission = Permission::where('name', 'databases.select')->firstOrFail();
    $this->user->permissions()->attach($permission);
    $this->post('http://acme.localhost/databases/select', ['database' => $this->other->id])->assertRedirect();
    $this->user->permissions()->detach($permission);
    $this->user->unsetRelation('permissions');
    $this->get($this->probe)->assertOk()->assertJsonPath('resolved_operational_database', $this->other->id);
});

it('persists selection across sessions and overrides stale selections for everyone', function () {
    $this->user->permissions()->attach(Permission::where('name', 'databases.select')->firstOrFail());
    $this->post('http://acme.localhost/databases/select', ['database' => $this->other->id])->assertRedirect();
    expect($this->other->fresh()->is_default)->toBeTrue()
        ->and($this->default->fresh()->is_default)->toBeFalse()
        ->and($this->tenant->operationalDatabases()->where('is_default', true)->count())->toBe(1);

    $this->flushSession();
    $this->get($this->probe)->assertOk()->assertJsonPath('resolved_operational_database', $this->other->id);
    $this->withSession([RequireOperationalDatabase::SESSION_KEY => $this->default->id])->get($this->probe)
        ->assertOk()->assertJsonPath('resolved_operational_database', $this->other->id);

    $employee = create_tenant_user('employee@acme.test');
    grant_operational_database_access($employee, $this->other);
    $this->actingAs($employee, 'tenant')->withSession([RequireOperationalDatabase::SESSION_KEY => $this->default->id])
        ->get($this->probe)->assertOk()->assertJsonPath('resolved_operational_database', $this->other->id);

    $this->actingAs($this->user, 'tenant')->post('http://acme.localhost/databases/select', ['database' => $this->default->id])->assertRedirect();
    $this->get($this->probe)->assertOk()->assertJsonPath('resolved_operational_database', $this->default->id);
    $this->actingAs($employee, 'tenant')->get($this->probe)->assertForbidden();
});

it('does not change the persisted workspace database when selection fails', function () {
    $this->user->permissions()->attach(Permission::where('name', 'databases.select')->firstOrFail());
    $this->user->databases()->where('tenant_database_id', $this->other->id)->delete();
    $this->post('http://acme.localhost/databases/select', ['database' => $this->other->id])->assertForbidden();
    $this->other->update(['status' => DatabaseStatus::SUSPENDED]);
    $this->post('http://acme.localhost/databases/select', ['database' => $this->other->id])->assertNotFound();
    expect($this->tenant->defaultOperationalDatabase()->id)->toBe($this->default->id)
        ->and($this->other->fresh()->is_default)->toBeFalse();
});
