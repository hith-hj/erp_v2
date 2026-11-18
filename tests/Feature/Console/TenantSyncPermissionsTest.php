<?php

declare(strict_types=1);

use App\Enums\ReferenceResource;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Services\Database\TenantConnectionManager;
use Database\Seeders\Primary\RbacSeeder;

beforeEach(function () {
    $this->tenant = create_tenant_with_domain('sidebar.localhost');
    create_tenant_primary_database($this->tenant);
    $this->seed(RbacSeeder::class);
    $this->user = create_tenant_user();
    $this->user->roles()->attach(Role::where('name', 'admin')->firstOrFail());
    $this->actingAs($this->user, 'tenant');
});

it('restores missing catalogue grants and sidebar links for existing tenant admins', function () {
    $admin = Role::where('name', 'admin')->firstOrFail();
    $admin->permissions()->detach(Permission::where('name', 'partners.*')->firstOrFail());
    Permission::where('name', 'like', 'partners.%')->delete();
    $this->get('http://sidebar.localhost/dashboard')->assertOk()->assertDontSee('http://sidebar.localhost/partners', false);

    $this->artisan('tenant:sync-permissions', ['--tenant' => $this->tenant->id])->assertSuccessful();
    app(TenantConnectionManager::class)->initializeTenant($this->tenant);
    $this->user->unsetRelations();
    $response = $this->get('http://sidebar.localhost/dashboard')->assertOk();
    foreach (ReferenceResource::cases() as $resource) {
        $response->assertSee('http://sidebar.localhost/'.$resource->value, false);
    }
});

it('supports dry runs and preserves customized grants without broadening ordinary roles', function () {
    $admin = Role::where('name', 'admin')->firstOrFail();
    $partnerGrant = Permission::where('name', 'partners.*')->firstOrFail();
    $admin->permissions()->detach($partnerGrant);
    $manager = Role::where('name', 'manager')->firstOrFail();
    $manager->permissions()->attach(Permission::where('name', 'units.view')->firstOrFail());
    $before = $manager->permissions()->pluck('name')->sort()->values()->all();

    $this->artisan('tenant:sync-permissions', ['--tenant' => $this->tenant->id, '--dry-run' => true])->assertSuccessful();
    app(TenantConnectionManager::class)->initializeTenant($this->tenant);
    expect($admin->permissions()->where('name', 'partners.*')->exists())->toBeFalse();

    foreach ([1, 2] as $run) {
        $this->artisan('tenant:sync-permissions', ['--tenant' => $this->tenant->id])->assertSuccessful();
    }
    app(TenantConnectionManager::class)->initializeTenant($this->tenant);
    expect($admin->permissions()->where('name', 'partners.*')->count())->toBe(1)
        ->and($manager->permissions()->pluck('name')->sort()->values()->all())->toBe($before);
});

it('rejects an unknown tenant without changing the permission catalogue', function () {
    $this->artisan('tenant:sync-permissions', ['--tenant' => 'unknown'])->assertFailed();
    expect(Permission::count())->toBe(count(Permission::NAMES));
});

it('adds missing job roles to existing tenants only when synchronization is applied', function () {
    Role::whereIn('name', ['data-entry', 'cash-manager', 'sales', 'purchases', 'warehouse-manager', 'accountant'])->delete();
    $this->artisan('tenant:sync-permissions', ['--tenant' => $this->tenant->id, '--dry-run' => true])->assertSuccessful();
    app(TenantConnectionManager::class)->initializeTenant($this->tenant);
    expect(Role::where('name', 'cash-manager')->exists())->toBeFalse();

    $this->artisan('tenant:sync-permissions', ['--tenant' => $this->tenant->id])->assertSuccessful();
    app(TenantConnectionManager::class)->initializeTenant($this->tenant);
    expect(Role::pluck('name')->all())->toEqualCanonicalizing(RbacSeeder::ROLES)
        ->and(Role::where('name', 'cash-manager')->sole()->permissions()->where('name', 'partner-finance.pay')->exists())->toBeTrue();
});
