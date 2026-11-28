<?php

declare(strict_types=1);

use App\Exceptions\PlanLimitExceededException;
use App\Exceptions\TenantException;
use App\Http\Middleware\ClearTenancyContext;
use App\Http\Middleware\ConfigureSessionContext;
use App\Http\Middleware\EnsureCentralHost;
use App\Http\Middleware\EnsureTenantHost;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\InitializePrimaryDatabase;
use App\Http\Middleware\RecordRequestMetrics;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Tenancy: pick the per-context session table/connection before the
        // session middleware of the `web` group runs. This is the only piece of
        // tenancy that must be *global*: the session store is created by the
        // framework's StartSession, so the central-vs-tenant decision has to be
        // made ahead of it.
        $middleware->prepend(ConfigureSessionContext::class);
        $middleware->prepend(RecordRequestMetrics::class);
        $middleware->web(append: [App\Http\Middleware\SetLocale::class]);

        /*
        |--------------------------------------------------------------------------
        | Tenancy middleware priority
        |--------------------------------------------------------------------------
        |
        | Declaration order alone does NOT decide when route middleware runs.
        | Laravel sorts each route's middleware by Kernel::$middlewarePriority,
        | and that list contains `SubstituteBindings` (from the `web` group) at a
        | *higher* index than `auth`, which resolves to its
        | AuthenticatesRequests interface index.
        |
        | The sorter therefore hoists `auth:tenant` to sit immediately after
        | `SubstituteBindings` — i.e. BEFORE tenant-identify and
        | tenant-primary-database. `auth:tenant` then resolves Primary\User
        | against a still-unbound `primary` connection and queries the
        | placeholder config (mysql/127.0.0.1/placeholder) instead of the
        | tenant's own database.
        |
        | Declaring the tenant-resolution chain here — immediately before the
        | authenticators, and therefore before SubstituteBindings — pins the
        | real execution order to the one the design documents: identify the
        | tenant, bind its connection, and only then authenticate.
        |
        | Order of these calls is significant: each entry is inserted directly
        | before the authenticator, so they end up in the order listed.
        |
        */
        foreach ([
            ClearTenancyContext::class,
            EnsureCentralHost::class,
            EnsureTenantHost::class,
            IdentifyTenant::class,
            InitializePrimaryDatabase::class,
        ] as $tenancy) {
            $middleware->prependToPriorityList(AuthenticatesRequests::class, $tenancy);
        }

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
        $exceptions->shouldRenderJsonWhen(fn (Illuminate\Http\Request $request): bool => $request->is('api/v1/*') || $request->expectsJson());
        $exceptions->render(function (App\Exceptions\StaleRecordException $exception) {
            return response(__('Reference data changed. Reload and try again.'), Response::HTTP_CONFLICT);
        });
        /*
        |----------------------------------------------------------------------
        | Domain exception mapping
        |----------------------------------------------------------------------
        |
        | Defined once here so every entry point agrees on the status code for a
        | given domain failure, instead of each controller and command repeating
        | its own try/catch translation.
        |
        | Controllers that need a *field-level* validation error (so a form can
        | show the message next to the input) still catch the exception and throw
        | a ValidationException themselves — that renders as a 302 redirect back
        | with errors, which is what a form post wants. These handlers are the
        | fallback for every path that does not translate it explicitly.
        |
        */

        $exceptions->render(function (PlanLimitExceededException $e) {
            return response($e->getMessage(), Response::HTTP_FORBIDDEN);
        });

        $exceptions->render(function (TenantException $e) {
            // A missing plan or an unusable database is a server-side
            // configuration fault, not something the visitor did wrong, so it
            // must not be dressed up as a 422 that invites them to correct it.
            report($e);

            return response('The tenant could not be served.', Response::HTTP_INTERNAL_SERVER_ERROR);
        });
    })->create();
