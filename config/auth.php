<?php

declare(strict_types=1);

use App\Models\Central\User as CentralUser;
use App\Models\Primary\User as PrimaryUser;

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | The default guard is the central guard: console commands and central code
    | paths are never implicitly authenticated as a tenant user. Tenant routes
    | explicitly switch to the `tenant` guard (Spec §14).
    |
    */

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'central'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'central_users'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Two completely separate session guards are used so an ACME user can never
    | authenticate against Globex (or against the central app) and vice versa:
    |
    |   central -> central_users (central.central_users table)
    |   tenant  -> tenant_users  (primary.users table of the resolved tenant)
    |
    | Both use session storage; ConfigureSessionContext pins each context to its
    | own session table before the session middleware runs.
    |
    */

    'guards' => [
        'central' => [
            'driver' => 'session',
            'provider' => 'central_users',
        ],

        'tenant' => [
            'driver' => 'session',
            'provider' => 'tenant_users',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | Every provider is bound to an explicit connection through its model:
    | Central\User declares `central`, Primary\User declares `primary` (the
    | dynamically configured per-tenant connection).
    |
    */

    'providers' => [
        'central_users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_CENTRAL_MODEL', CentralUser::class),
        ],

        'tenant_users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_TENANT_MODEL', PrimaryUser::class),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | Token tables live in the database of the provider they belong to: central
    | reset tokens in the central registry, tenant reset tokens in the tenant's
    | primary database.
    |
    */

    'passwords' => [
        'central_users' => [
            'provider' => 'central_users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],

        'tenant_users' => [
            'provider' => 'tenant_users',
            'table' => env('AUTH_TENANT_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    */

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

];
