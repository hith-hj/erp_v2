<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 11.6 / 12.7 — Route groups & middleware wiring (Spec §12, §13, §36)
|--------------------------------------------------------------------------
*/

use App\Providers\CentralRouteServiceProvider;
use App\Providers\TenantRouteServiceProvider;
use Illuminate\Support\Facades\Route;

it('defines the canonical central middleware chain', function () {
    expect(CentralRouteServiceProvider::MIDDLEWARE)->toBe([
        'clear-tenancy-context',
        'web',
        'central-host',
        'scoped-cache',
        'scoped-queue',
        'scoped-storage',
    ]);
});

it('defines the canonical tenant middleware chain', function () {
    expect(TenantRouteServiceProvider::MIDDLEWARE)->toBe([
        'clear-tenancy-context',
        'web',
        'tenant-host',
        'tenant-identify',
        'tenant-primary-database',
        'scoped-cache',
        'scoped-queue',
        'scoped-storage',
    ]);
});

it('runs the tenancy context cleanup outermost in both contexts', function () {
    // Being first in the chain is what makes it unwind last, after every other
    // middleware has produced the response (Step 15.14 / Spec §36).
    foreach ([
        CentralRouteServiceProvider::MIDDLEWARE,
        TenantRouteServiceProvider::MIDDLEWARE,
    ] as $middleware) {
        expect($middleware[0])->toBe('clear-tenancy-context');
    }
});

it('registers every named route of both contexts', function () {
    $names = [
        'central.home',
        'central.login',
        'central.login.attempt',
        'central.logout',
        'central.dashboard',
        'central.tenants.index',
        'central.tenants.store',
        'central.tenants.show',
        'central.tenants.databases.index',
        'central.tenants.databases.store',
        'tenant.login',
        'tenant.login.attempt',
        'tenant.logout',
        'tenant.dashboard',
        'tenant.profile',
        'tenant.settings',
        'tenant.databases.index',
        'tenant.databases.select',
        'tenant.materials.index',
        'tenant.materials.create',
        'tenant.materials.store',
        'tenant.materials.show',
        'tenant.materials.update',
        'tenant.materials.destroy',
    ];

    foreach ($names as $name) {
        expect(Route::has($name))->toBeTrue();
    }
});

it('loads tenant routes through the canonical tenant middleware chain', function () {
    $route = Route::getRoutes()->getByName('tenant.dashboard');

    expect($route)->not->toBeNull();

    $middleware = $route->gatherMiddleware();

    foreach (TenantRouteServiceProvider::MIDDLEWARE as $alias) {
        expect($middleware)->toContain($alias);
    }

    expect($middleware)->toContain('auth:tenant');
});

it('scopes operational routes to the data source and re-scopes all three managers', function () {
    $middleware = Route::getRoutes()->getByName('tenant.materials.index')->gatherMiddleware();

    foreach (['tenant-data-source', 'tenant-operational-database', 'scoped-cache', 'scoped-queue', 'scoped-storage'] as $alias) {
        expect($middleware)->toContain($alias);
    }

    $authPosition = array_search('auth:tenant', $middleware, true);
    $dataSourcePosition = array_search('tenant-data-source', $middleware, true);

    // Tenant ownership/access checks only ever run for an authenticated user.
    expect($authPosition)->toBeInt()
        ->and($dataSourcePosition)->toBeInt()
        ->and($authPosition)->toBeLessThan($dataSourcePosition);
});

it('keeps the data source selector outside the data-source middleware', function () {
    // A user whose selected data source just became unavailable must still be
    // able to reach the selector in order to switch away from it (Spec §16).
    foreach (['tenant.databases.index', 'tenant.databases.select'] as $name) {
        $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();

        expect($middleware)->toContain('auth:tenant')
            ->and($middleware)->not->toContain('tenant-data-source');
    }
});

it('scopes central routes to the central context only', function () {
    $middleware = Route::getRoutes()->getByName('central.dashboard')->gatherMiddleware();

    expect($middleware)
        ->toContain('web')
        ->toContain('central-host')
        ->toContain('auth:central')
        ->toContain('scoped-cache')
        ->not->toContain('tenant-identify')
        ->not->toContain('tenant-data-source');
});

it('keeps the login screens reachable without authentication', function () {
    foreach (['central.login', 'central.login.attempt', 'tenant.login', 'tenant.login.attempt'] as $name) {
        $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();

        expect($middleware)->not->toContain('auth:central')
            ->and($middleware)->not->toContain('auth:tenant');
    }
});
