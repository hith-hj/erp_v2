<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| In this multi-database tenancy setup, routes are partitioned into central
| and tenant route files. Both are loaded here; host-based middleware
| (EnsureCentralHost / EnsureTenantHost) plus the `central` / `tenant` auth
| guards keep the two contexts strictly apart, so a route can never be
| reached from the wrong host, nor with the wrong kind of session.
|
| Each file owns its own `web` / host / auth middleware group and name prefix
| (`central.` / `tenant.`), so the definitions stay in one place.
|
*/

Illuminate\Support\Facades\Route::post('/locale', App\Http\Controllers\LocaleController::class)->name('locale');
Illuminate\Support\Facades\Route::domain(config('tenancy.platform_host'))->get('/', [App\Http\Controllers\LandingController::class, 'platform'])->name('platform.home');

require __DIR__.'/central.php';
require __DIR__.'/tenant.php';
require __DIR__.'/apps.php';
