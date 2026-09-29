<?php

declare(strict_types=1);

use App\Http\Controllers\Central\AuthController;
use App\Http\Controllers\Central\DashboardController;
use App\Http\Controllers\Central\TenantController;
use App\Http\Controllers\Central\TenantDatabaseController;
use App\Providers\CentralRouteServiceProvider;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Central Routes (Spec §13, §24)
|--------------------------------------------------------------------------
|
| Served from the central admin host only: `central-host`
| (EnsureCentralHost) rejects every tenant host with a 404, so a central route
| can never be reached from a tenant subdomain.
|
| Central users authenticate against the central registry (`central` guard →
| central_users) and use the `central_sessions` table. The root path is a
| convenience redirect into the dashboard, which itself bounces guests to the
| login screen.
|
*/

// The central context is pinned to the configured central host *at the router
// level*. `routes/central.php` is loaded before `routes/tenant.php`, and both
// contexts intentionally reuse the same URIs (`/login`, `/dashboard`,
// `/logout`). Without a domain constraint the later-loaded tenant routes would
// overwrite the central ones in the router's single (method + domain + uri)
// keyed collection. Declaring the domain gives the two contexts distinct keys,
// and the matcher then rejects central routes on every other host (Spec §13,
// §27) — `central-host` (EnsureCentralHost) still guards them afterwards.
Route::middleware(CentralRouteServiceProvider::MIDDLEWARE)
    ->domain(central_host())
    ->name(CentralRouteServiceProvider::NAME_PREFIX)
    ->group(function (): void {
        Route::get('/', fn () => redirect()->route('central.dashboard'))->name('home');

        Route::middleware(['guest:central', 'throttle:10,1'])->group(function (): void {
            Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
            Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
        });

        Route::middleware('auth:central')->group(function (): void {
            Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

            Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
            Route::get('/profile', [DashboardController::class, 'profile'])->name('profile');
            Route::get('/settings', [DashboardController::class, 'settings'])->name('settings');

            Route::get('/tenants', [TenantController::class, 'index'])->name('tenants.index');
            Route::post('/tenants', [TenantController::class, 'store'])->name('tenants.store');
            Route::get('/tenants/{tenant}', [TenantController::class, 'show'])->name('tenants.show');

            // Phase 14 — central-to-tenant handoff ("Enter tenant").
            Route::post('/tenants/{tenant}/handoff', [TenantController::class, 'handoff'])
                ->name('tenants.handoff');

            Route::get('/tenants/{tenant}/databases', [TenantDatabaseController::class, 'index'])
                ->name('tenants.databases.index');
            Route::post('/tenants/{tenant}/databases', [TenantDatabaseController::class, 'store'])
                ->name('tenants.databases.store');
        });
    });
