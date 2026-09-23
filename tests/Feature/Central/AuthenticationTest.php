<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 8 — Central authentication (Step 8.1 / Spec §14)
|--------------------------------------------------------------------------
*/

use App\Models\Central\User as CentralUser;
use App\Models\Primary\User as PrimaryUser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

it('authenticates a central user against the central registry', function () {
    $centralUser = CentralUser::create([
        'name' => 'Central Admin',
        'email' => 'admin@admin.localhost',
        'password' => Hash::make('password'),
    ]);

    expect(CentralUser::count())->toBe(1)
        ->and(CentralUser::first()->getConnectionName())->toBe('central');

    expect(Auth::guard('central')->attempt([
        'email' => 'admin@admin.localhost',
        'password' => 'password',
    ]))->toBeTrue();

    expect(Auth::guard('central')->user()->id)->toBe($centralUser->id);
});

it('rejects invalid central credentials', function () {
    CentralUser::create([
        'name' => 'Central Admin',
        'email' => 'admin@admin.localhost',
        'password' => Hash::make('password'),
    ]);

    expect(Auth::guard('central')->attempt([
        'email' => 'admin@admin.localhost',
        'password' => 'wrong-password',
    ]))->toBeFalse();

    expect(Auth::guard('central')->check())->toBeFalse();
});

it('guards central routes with the central guard', function () {
    $uri = tenancy_probe_route(['web', 'central-host', 'auth:central']);

    $this->getJson('http://'.central_host().$uri)->assertUnauthorized();

    $admin = CentralUser::create([
        'name' => 'Central Admin',
        'email' => 'admin@admin.localhost',
        'password' => Hash::make('password'),
    ]);

    $this->actingAs($admin, 'central')
        ->get('http://'.central_host().$uri)
        ->assertOk();
});

it('never authenticates a tenant user on the central guard', function () {
    $tenant = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($tenant);
    $tenantUser = create_tenant_user('admin@acme.test');

    $uri = tenancy_probe_route(['web', 'central-host', 'auth:central']);

    $this->actingAs($tenantUser, 'tenant')
        ->getJson('http://'.central_host().$uri)
        ->assertUnauthorized();

    expect(Auth::guard('central')->user())->toBeNull();
});

it('keeps central users out of the tenant guard', function () {
    $tenant = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($tenant);

    $admin = CentralUser::create([
        'name' => 'Central Admin',
        'email' => 'admin@admin.localhost',
        'password' => Hash::make('password'),
    ]);

    $uri = tenancy_probe_route([
        'web',
        'tenant-host',
        'tenant-identify',
        'tenant-primary-database',
        'auth:tenant',
    ]);

    $this->actingAs($admin, 'central')
        ->getJson('http://acme.localhost'.$uri)
        ->assertUnauthorized();

    expect(PrimaryUser::count())->toBe(0);
});
