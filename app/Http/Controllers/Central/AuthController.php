<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Http\Controllers\SessionAuthController;

/**
 * Central admin authentication.
 *
 * Central users live in the central registry (`central_users`) and authenticate
 * with the `central` guard. A tenant user can never satisfy this guard, and a
 * central user can never satisfy the `tenant` guard — the two resolve entirely
 * different providers and databases.
 *
 * The flow itself lives in {@see SessionAuthController}; this class only
 * declares which guard, view and routes this context uses.
 */
final class AuthController extends SessionAuthController
{
    protected function guard(): string
    {
        return 'central';
    }

    protected function loginView(): string
    {
        return 'central.login';
    }

    protected function loginRoute(): string
    {
        return 'central.login';
    }

    protected function dashboardRoute(): string
    {
        return 'central.dashboard';
    }
}
