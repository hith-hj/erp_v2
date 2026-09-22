<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| In this multi-database tenancy setup, routes are partitioned into central
| and tenant route files. web.php loads both; host-based middleware
| (EnsureCentralHost, EnsureTenantHost) enforces isolation. Central routes
| are loaded first so that the root "/" falls through to the central app.
|
*/

Route::name('tenant.')->group(function (): void {
    require __DIR__ . '/tenant.php';
});

Route::name('central.')->group(function (): void {
    require __DIR__ . '/central.php';
});
