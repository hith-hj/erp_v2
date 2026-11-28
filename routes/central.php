<?php

declare(strict_types=1);

use App\Http\Controllers\Central\AuthController;
use App\Http\Controllers\Central\DashboardController;
use App\Http\Controllers\Central\FeatureController;
use App\Http\Controllers\Central\PlanController;
use App\Http\Controllers\Central\SubscriptionController;
use App\Http\Controllers\Central\SystemMonitoringController;
use App\Http\Controllers\Central\TenantAdminController;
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
Route::post('/api/v1/app-setup/verify', App\Http\Controllers\Central\AppSetupController::class)
    ->domain(central_host())->middleware(['clear-tenancy-context', 'central-host', 'throttle:30,1'])
    ->name('central.api.app-setup.verify');

Route::middleware(CentralRouteServiceProvider::MIDDLEWARE)
    ->domain(central_host())
    ->name(CentralRouteServiceProvider::NAME_PREFIX)
    ->group(function (): void {
        Route::get('/', [App\Http\Controllers\LandingController::class, 'central'])->name('home');

        Route::middleware(['guest:central', 'throttle:10,1'])->group(function (): void {
            Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
            Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
        });

        Route::middleware('auth:central')->group(function (): void {
            Route::get('/system-monitoring', SystemMonitoringController::class)->name('monitoring.index');
            Route::get('/feedback', [App\Http\Controllers\Central\FeedbackController::class, 'index'])->name('feedback.index');
            Route::patch('/feedback/{feedback}', [App\Http\Controllers\Central\FeedbackController::class, 'update'])->name('feedback.update');
            Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

            Route::controller(DashboardController::class)->group(function () {
                Route::get('/dashboard', 'index')->name('dashboard');
                Route::get('/profile', 'profile')->name('profile');
                Route::get('/settings', 'settings')->name('settings');
            });

            Route::name('tenants.')->group(function () {
                Route::patch('/tenants/{tenant}/app-features', App\Http\Controllers\Central\TenantAppFeaturesController::class)->name('app-features');
                Route::get('/tenants/{tenant}/admins', [TenantAdminController::class, 'index'])->name('admins.index');
                Route::put('/tenants/{tenant}/admins/{admin}', [TenantAdminController::class, 'update'])->name('admins.update');
                Route::controller(TenantController::class)->group(function () {
                    Route::get('/tenants', 'index')->name('index');
                    Route::get('/tenants/domain-availability', 'domainAvailability')->name('domain-availability');
                    Route::post('/tenants', 'store')->name('store');
                    Route::get('/tenants/{tenant}', 'show')->name('show');
                    Route::patch('/tenants/{tenant}/operational-driver', 'operationalDriver')->name('operational-driver');
                    Route::post('/tenants/{tenant}/handoff', 'handoff')->name('handoff');

                    // Operator lifecycle. Both are one-way switches guarded by
                    // `TenantStatus::transitionsFrom()`, so posting here can
                    // never bring a deleted tenant back.
                    Route::post('/tenants/{tenant}/suspend', 'suspend')->name('suspend');
                    Route::post('/tenants/{tenant}/activate', 'activate')->name('activate');
                });

                Route::controller(TenantDatabaseController::class)->group(function () {
                    Route::get('/tenants/{tenant}/databases', 'index')->name('databases.index');
                    Route::post('/tenants/{tenant}/databases', 'store')->name('databases.store');
                    Route::post('/tenants/{tenant}/databases/{database}/migrate', 'migrate')->name('databases.migrate');
                });
            });

            // Plan catalogue (Spec §5, §28).
            //
            // `/plans/create` and `/features/create` are declared *before* the
            // `{plan}` / `{feature}` patterns: a literal segment placed after a
            // parameter of the same name is never reached, because the
            // parameter matches first.
            Route::controller(PlanController::class)->name('plans.')->group(function () {
                Route::get('/plans', 'index')->name('index');
                Route::get('/plans/create', 'create')->name('create');
                Route::post('/plans', 'store')->name('store');
                Route::get('/plans/{plan}', 'edit')->name('edit');
                Route::match(['put', 'patch'], '/plans/{plan}', 'update')->name('update');
                Route::post('/plans/{plan}/fork', 'fork')->name('fork');
                Route::post('/plans/{plan}/retire', 'retire')->name('retire');
                Route::post('/plans/{plan}/restore', 'restore')->name('restore');
            });

            // Feature catalogue — what a plan may grant.
            Route::controller(FeatureController::class)->name('features.')->group(function () {
                Route::get('/features', 'index')->name('index');
            });

            // Tenant subscriptions (Spec §35): bind, extend and end one tenant's
            // entitlement. Every write here goes through SubscriptionManager.
            Route::controller(SubscriptionController::class)->name('subscriptions.')->group(function () {
                Route::get('/tenants/{tenant}/subscription', 'show')->name('show');
                Route::post('/tenants/{tenant}/subscription', 'store')->name('store');
                Route::post('/tenants/{tenant}/subscription/extend-time', 'extendTime')->name('extend-time');
                Route::post('/tenants/{tenant}/subscription/extend-feature', 'extendFeature')->name('extend-feature');
                Route::post('/tenants/{tenant}/subscription/extend-limit', 'extendLimit')->name('extend-limit');
                Route::post('/tenants/{tenant}/subscription/cancel', 'cancel')->name('cancel');
            });
        });
    });
