<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Phase 11.6 / 12.7 — Route groups & middleware wiring (Spec §12, §13, §36)
|--------------------------------------------------------------------------
*/

use App\Http\Middleware\EnsureCentralHost;
use App\Http\Middleware\EnsureTenantUserActive;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\InitializePrimaryDatabase;
use App\Http\Middleware\SetTenantLocale;
use App\Providers\CentralRouteServiceProvider;
use App\Providers\TenantRouteServiceProvider;
use Illuminate\Auth\Middleware\Authenticate;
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
        SetTenantLocale::class,
        'scoped-cache',
        'scoped-queue',
        'scoped-storage',
        EnsureTenantUserActive::class,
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

/**
 * The order middleware actually *executes* in, which is not the declared order.
 *
 * Laravel sorts each route's middleware by Kernel::$middlewarePriority.
 * `web` contributes SubstituteBindings at a higher index than the index `auth`
 * resolves to (via its AuthenticatesRequests interface), so the sorter hoists
 * `auth:tenant` to sit directly after SubstituteBindings — which places it
 * ahead of the tenancy chain unless the chain is itself prioritised.
 *
 * This is the assertion that would have caught the regression where
 * `auth:tenant` resolved Primary\User against an unbound `primary` connection
 * and queried the placeholder (mysql/127.0.0.1/placeholder) instead of the
 * tenant's own database. Asserting the declared chain (as above) does NOT
 * catch it, and the unit suite cannot either because the test harness pins
 * `primary` to an in-memory SQLite database.
 */
it('binds the tenant connection before it authenticates the tenant user', function () {
    $route = Route::getRoutes()->getByName('tenant.dashboard');

    expect($route)->not->toBeNull();

    // gatherRouteMiddleware() is what the kernel actually runs: it resolves
    // aliases and applies the priority sort. gatherMiddleware() would only
    // return the declared list, which is not the execution order.
    $resolved = app('router')->gatherRouteMiddleware($route);

    $position = static function (array $candidates) use ($resolved): ?int {
        foreach ($resolved as $index => $middleware) {
            foreach ($candidates as $candidate) {
                if ($middleware === $candidate || str_starts_with($middleware, $candidate.':')) {
                    return $index;
                }
            }
        }

        return null;
    };

    $identify = $position([IdentifyTenant::class]);
    $bind = $position([InitializePrimaryDatabase::class]);
    $auth = $position([Authenticate::class, 'auth']);

    expect($identify)->not->toBeNull()
        ->and($bind)->not->toBeNull()
        ->and($auth)->not->toBeNull();

    // The tenant must be identified, and its connection bound, *before* the
    // authenticator tries to load a user from that connection.
    expect($identify)->toBeLessThan($auth)
        ->and($bind)->toBeLessThan($auth);
});

it('authenticates a central user only after the host is verified', function () {
    $route = Route::getRoutes()->getByName('central.dashboard');

    expect($route)->not->toBeNull();

    $resolved = app('router')->gatherRouteMiddleware($route);

    $position = static function (array $candidates) use ($resolved): ?int {
        foreach ($resolved as $index => $middleware) {
            foreach ($candidates as $candidate) {
                if ($middleware === $candidate || str_starts_with($middleware, $candidate.':')) {
                    return $index;
                }
            }
        }

        return null;
    };

    $hostCheck = $position([EnsureCentralHost::class]);
    $auth = $position([Authenticate::class, 'auth']);

    expect($hostCheck)->not->toBeNull()
        ->and($auth)->not->toBeNull()
        ->and($hostCheck)->toBeLessThan($auth);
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
        'tenant.operational-databases.index',
        'tenant.operational-databases.select',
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

it('scopes operational routes to the operational database and re-scopes all three managers', function () {
    $middleware = Route::getRoutes()->getByName('tenant.materials.index')->gatherMiddleware();

    foreach (['require-operational-database', 'open-operational-database', 'scoped-cache', 'scoped-queue', 'scoped-storage'] as $alias) {
        expect($middleware)->toContain($alias);
    }

    $authPosition = array_search('auth:tenant', $middleware, true);
    $operationalDatabasePosition = array_search('require-operational-database', $middleware, true);

    // Tenant ownership/access checks only ever run for an authenticated user.
    expect($authPosition)->toBeInt()
        ->and($operationalDatabasePosition)->toBeInt()
        ->and($authPosition)->toBeLessThan($operationalDatabasePosition);
});

it('gates each material route behind its own verb', function () {
    // Each `can:` is the single source of truth: it authorises the request and
    // supplies the ability the side-nav derives visibility from.
    $abilities = [
        'tenant.materials.index' => 'can:materials.browse',
        'tenant.materials.show' => 'can:materials.browse',
        'tenant.materials.create' => 'can:materials.create',
        'tenant.materials.store' => 'can:materials.create',
        'tenant.materials.update' => 'can:materials.update',
        'tenant.materials.destroy' => 'can:materials.delete',
    ];

    foreach ($abilities as $name => $middleware) {
        expect(Route::getRoutes()->getByName($name)->gatherMiddleware())
            ->toContain($middleware);
    }
});

it('guards database and settings routes with their individual capabilities', function () {
    foreach ([
        'tenant.operational-databases.index' => 'databases.view',
        'tenant.operational-databases.select' => 'databases.select',
        'tenant.database-management.index' => 'databases.manage-access',
        'tenant.database-management.access' => 'databases.manage-access',
        'tenant.database-management.create' => 'databases.create',
        'tenant.database-management.store' => 'databases.create',
        'tenant.settings' => 'settings.view',
        'tenant.settings.update' => 'settings.update',
    ] as $name => $ability) {
        $guarded = array_filter(
            Route::getRoutes()->getByName($name)->gatherMiddleware(),
            static fn ($middleware): bool => is_string($middleware) && str_starts_with($middleware, 'can:')
        );

        expect($guarded)->toContain('can:'.$ability);
    }
});

it('keeps the operational database selector outside the operational database middleware', function () {
    // A user whose selected operational database just became unavailable must still be
    // able to reach the selector in order to switch away from it (Spec §16).
    foreach (['tenant.operational-databases.index', 'tenant.operational-databases.select'] as $name) {
        $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();

        expect($middleware)->toContain('auth:tenant')
            ->and($middleware)->not->toContain('require-operational-database');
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
        ->not->toContain('require-operational-database');
});

it('keeps the login screens reachable without authentication', function () {
    foreach (['central.login', 'central.login.attempt', 'tenant.login', 'tenant.login.attempt'] as $name) {
        $middleware = Route::getRoutes()->getByName($name)->gatherMiddleware();

        expect($middleware)->not->toContain('auth:central')
            ->and($middleware)->not->toContain('auth:tenant');
    }
});
