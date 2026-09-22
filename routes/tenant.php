<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Tenant Routes
|--------------------------------------------------------------------------
|
| Tenant routes are served from tenant subdomains (e.g. acme.localhost).
| They are guarded by the `tenant` auth guard and use the `sessions` table
| in the tenant's primary database. These routes are behind
| EnsureTenantHost, IdentifyTenant, InitializePrimaryDatabase middleware.
|
*/

Route::get('/dashboard', function () {
    return 'Tenant dashboard placeholder';
})->name('dashboard');
