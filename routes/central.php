<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Central Routes
|--------------------------------------------------------------------------
|
| Central routes are served from the central admin host (CENTRAL_HOST).
| These handle authentication, tenant management, and system-level
| operations. They are guarded by the `central` auth guard and use the
| `sessions` table in the central database.
|
*/

Route::get('/', function () {
    return view('welcome');
})->name('home');

Route::get('/dashboard', function () {
    return 'Central dashboard placeholder';
})->name('dashboard');
