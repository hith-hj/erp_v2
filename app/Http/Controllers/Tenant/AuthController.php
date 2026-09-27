<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\SessionAuthController;

/**
 * Tenant user authentication.
 *
 * Credentials are validated against the tenant's **own** primary database: the
 * `tenant` guard's provider resolves `Primary\User`, which declares the
 * dynamically configured `primary` connection. An ACME user therefore cannot
 * authenticate on Globex — their row simply is not in Globex's database.
 *
 * The flow itself lives in {@see SessionAuthController}.
 */
final class AuthController extends SessionAuthController
{
    protected function guard(): string
    {
        return 'tenant';
    }

    protected function loginView(): string
    {
        return 'tenant.login';
    }

    protected function loginRoute(): string
    {
        return 'tenant.login';
    }

    protected function dashboardRoute(): string
    {
        return 'tenant.dashboard';
    }
}
