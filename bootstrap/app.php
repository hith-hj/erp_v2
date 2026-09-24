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

        // Step 11.2 — guests/authenticated users are redirected *within their
        // own host context* using host-relative paths. Never cross hosts, and
        // never fall back to a `login` route name that does not exist (the
        // route names are `central.login` / `tenant.login`).
        $middleware->redirectTo(
            guests: static fn (): string => '/login',
            users: static fn (): string => '/dashboard',
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
