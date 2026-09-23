<?php

declare(strict_types=1);

use App\Http\Middleware\ConfigureSessionContext;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Tenancy: pick the per-context session table/connection before the
        // session middleware of the `web` group runs (Step 8.2). Global
        // middleware always executes before route middleware, including the
        // `web` group, so this is the earliest safe hook.
        $middleware->prepend(ConfigureSessionContext::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
