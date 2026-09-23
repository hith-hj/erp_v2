<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 8 — Tenant authentication isolation (Step 8.1 / Spec §14)
|--------------------------------------------------------------------------
*/

use App\Models\Primary\User as PrimaryUser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

it('authenticates a tenant user against the tenant primary database', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    create_tenant_user('admin@acme.test', ['password' => Hash::make('secret')]);

    expect(Auth::guard('tenant')->attempt([
        'email' => 'admin@acme.test',
        'password' => 'secret',
    ]))->toBeTrue();

    expect(Auth::guard('tenant')->user())->toBeInstanceOf(PrimaryUser::class)
        ->and(Auth::guard('tenant')->user()->email)->toBe('admin@acme.test')
        ->and(Auth::guard('tenant')->user()->getConnectionName())->toBe('primary');
});

it('rejects invalid tenant credentials', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    create_tenant_user('admin@acme.test');

    expect(Auth::guard('tenant')->attempt([
        'email' => 'admin@acme.test',
        'password' => 'not-the-password',
    ]))->toBeFalse();
});

it('does not authenticate an ACME user against Globex', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);
    create_tenant_user('admin@acme.test');

    $globex = create_tenant_with_domain('globex.localhost');
    create_tenant_primary_database($globex);

    // The primary connection now points at Globex: the ACME credentials must
    // simply not exist here.
    expect(Auth::guard('tenant')->attempt([
        'email' => 'admin@acme.test',
        'password' => 'password',
    ]))->toBeFalse();

    expect(PrimaryUser::query()->count())->toBe(0);

    create_tenant_user('admin@globex.test');

    expect(Auth::guard('tenant')->attempt([
        'email' => 'admin@globex.test',
        'password' => 'password',
    ]))->toBeTrue();

    expect(Auth::guard('tenant')->user()->email)->toBe('admin@globex.test');
});

it('serves tenant routes only to users of that tenant', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);
    $acmeUser = create_tenant_user('admin@acme.test');

    $uri = tenancy_probe_route([
        'web',
        'tenant-host',
        'tenant-identify',
        'tenant-primary-database',
        'auth:tenant',
    ]);

    $this->getJson('http://acme.localhost'.$uri)->assertUnauthorized();

    $this->actingAs($acmeUser, 'tenant')
        ->get('http://acme.localhost'.$uri)
        ->assertOk()
        ->assertJsonPath('tenant', $acme->id);
});

it('does not accept an ACME tenant session on the Globex host', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    $acmePrimary = create_tenant_primary_database($acme);
    $acmeUser = create_tenant_user('admin@acme.test');

    $globex = create_tenant_with_domain('globex.localhost');
    $globexPrimary = create_tenant_primary_database($globex);
    create_tenant_user('admin@globex.test');

    $uri = tenancy_probe_route([
        'web',
        'tenant-host',
        'tenant-identify',
        'tenant-primary-database',
    ]);

    // Simulate an ACME session being presented on the Globex host: only the
    // safe session identifier travels (never the user object). Globex's
    // primary database has no such user, so the session resolves to nobody
    // there — while it still resolves ACME's user on the ACME host.
    $guard = Auth::guard('tenant');
    $guard->getSession()->put($guard->getName(), $acmeUser->getAuthIdentifier());

    $this->getJson('http://globex.localhost'.$uri)
        ->assertOk()
        ->assertJsonPath('tenant', $globex->id)
        ->assertJsonPath('primary_database', $globexPrimary->path)
        ->assertJsonPath('tenant_user', null);

    $this->getJson('http://acme.localhost'.$uri)
        ->assertOk()
        ->assertJsonPath('tenant', $acme->id)
        ->assertJsonPath('primary_database', $acmePrimary->path)
        ->assertJsonPath('tenant_user', $acmeUser->id);
});

it('validates tenant credentials against the tenant primary database', function () {
    $acme = create_tenant_with_domain('acme.localhost');
    create_tenant_primary_database($acme);

    create_tenant_user('admin@acme.test', ['password' => Hash::make('secret')]);

    expect(Auth::guard('tenant')->validate([
        'email' => 'admin@acme.test',
        'password' => 'secret',
    ]))->toBeTrue()
        ->and(Auth::guard('tenant')->validate([
            'email' => 'admin@acme.test',
            'password' => 'nope',
        ]))->toBeFalse();
});
