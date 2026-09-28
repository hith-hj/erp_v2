<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 8 — RBAC (Steps 8.3–8.4 / Spec §15)
|--------------------------------------------------------------------------
*/

use App\Models\Central\User as CentralUser;
use App\Models\Primary\Permission;
use App\Models\Primary\Role;
use App\Models\Primary\TenantSetting;
use App\Models\Primary\User;
use Database\Seeders\Primary\RbacSeeder;
use Database\Seeders\Primary\TenantSettingsSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

uses(Tests\TestCase::class);

beforeEach(function () {
    $this->seed(RbacSeeder::class);
});

it('configures separate central and tenant guards and providers', function () {
    expect(config('auth.defaults.guard'))->toBe('central')
        ->and(config('auth.guards.central.provider'))->toBe('central_users')
        ->and(config('auth.guards.tenant.provider'))->toBe('tenant_users');

    expect(Auth::guard('central')->getProvider()->getModel())->toBe(CentralUser::class)
        ->and(Auth::guard('tenant')->getProvider()->getModel())->toBe(User::class);

    // The providers are bound to their own physical databases.
    expect((new CentralUser)->getConnectionName())->toBe('central')
        ->and((new User)->getConnectionName())->toBe('primary');
});

it('seeds the tenant roles and permissions', function () {
    expect(Role::query()->orderBy('name')->pluck('name')->all())
        ->toBe(['admin', 'manager', 'user'])
        ->and(Permission::query()->orderBy('name')->pluck('name')->all())
        ->toBe(['databases.*', 'users.*']);
});

it('grants every permission to admin, database permissions to manager and none to user', function () {
    $admin = Role::where('name', 'admin')->firstOrFail();
    $manager = Role::where('name', 'manager')->firstOrFail();
    $user = Role::where('name', 'user')->firstOrFail();

    expect($admin->permissions()->pluck('name')->sort()->values()->all())
        ->toBe(['databases.*', 'users.*'])
        ->and($manager->permissions()->pluck('name')->all())
        ->toBe(['databases.*'])
        ->and($user->permissions()->count())->toBe(0);
});

it('seeds roles and permissions idempotently', function () {
    $this->seed(RbacSeeder::class);

    expect(Role::count())->toBe(3)
        ->and(Permission::count())->toBe(2);
});

it('expands wildcard permissions when answering hasPermission', function () {
    $admin = create_tenant_user('admin@acme.test');
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail()->id);

    $manager = create_tenant_user('manager@acme.test');
    $manager->roles()->attach(Role::where('name', 'manager')->firstOrFail()->id);

    $plain = create_tenant_user('user@acme.test');
    $plain->roles()->attach(Role::where('name', 'user')->firstOrFail()->id);

    expect($admin->hasPermission('users.view'))->toBeTrue()
        ->and($admin->hasPermission('users.*'))->toBeTrue()
        ->and($admin->hasPermission('databases.delete'))->toBeTrue();

    expect($manager->hasPermission('databases.select'))->toBeTrue()
        ->and($manager->hasPermission('users.view'))->toBeFalse();

    expect($plain->hasPermission('users.view'))->toBeFalse()
        ->and($plain->hasPermission('databases.*'))->toBeFalse();
});

it('answers hasRole and hasAnyRole', function () {
    $user = create_tenant_user();
    $user->roles()->attach(Role::where('name', 'manager')->firstOrFail()->id);

    expect($user->hasRole('manager'))->toBeTrue()
        ->and($user->hasAnyRole(['admin', 'manager']))->toBeTrue()
        ->and($user->hasAnyRole(['admin', 'user']))->toBeFalse();
});

it('authorises administrative abilities through permissions and the admin role', function () {
    $manager = create_tenant_user('manager@acme.test');
    $manager->roles()->attach(Role::where('name', 'manager')->firstOrFail()->id);

    $plain = create_tenant_user('user@acme.test');
    $plain->roles()->attach(Role::where('name', 'user')->firstOrFail()->id);

    expect(Gate::forUser($manager)->allows('manage-databases'))->toBeTrue()
        ->and(Gate::forUser($manager)->allows('manage-users'))->toBeFalse()
        ->and(Gate::forUser($plain)->allows('manage-databases'))->toBeFalse()
        ->and(Gate::forUser($plain)->allows('manage-users'))->toBeFalse();
});

it('never bypasses the explicit operational database grant, not even for admins', function () {
    $admin = create_tenant_user('admin@acme.test');
    $admin->roles()->attach(Role::where('name', 'admin')->firstOrFail()->id);

    $tenant = App\Models\Central\Tenant::factory()->create();
    $operationalDatabase = App\Models\Central\TenantDatabase::factory()->create(['tenant_id' => $tenant->id]);
    $other = App\Models\Central\TenantDatabase::factory()->create(['tenant_id' => $tenant->id]);

    expect(Gate::forUser($admin)->allows('manage-databases'))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('select-database', $operationalDatabase))->toBeFalse();

    grant_operational_database_access($admin, $operationalDatabase);

    expect(Gate::forUser($admin)->allows('select-database', $operationalDatabase))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('select-database', $other))->toBeFalse();
});

it('seeds tenant settings idempotently', function () {
    $this->seed(TenantSettingsSeeder::class);
    $this->seed(TenantSettingsSeeder::class);

    expect(TenantSetting::count())->toBe(2)
        ->and(TenantSetting::where('key', 'timezone')->value('value'))->toBe('UTC')
        ->and(TenantSetting::where('key', 'locale')->value('value'))->toBe('en');
});
