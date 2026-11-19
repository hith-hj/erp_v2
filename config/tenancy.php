<?php

declare(strict_types=1);

return [
    'platform_host' => env('PLATFORM_HOST', 'platform.localhost'),

    /*
    |--------------------------------------------------------------------------
    | Central Host
    |--------------------------------------------------------------------------
    |
    | The host that serves the central admin application. Kept in config so
    | host validation never depends on request input (Spec §12, §27).
    |
    */

    'central_host' => env('CENTRAL_HOST', 'admin.localhost'),

    /*
    |--------------------------------------------------------------------------
    | Tenant Domain Suffix
    |--------------------------------------------------------------------------
    |
    | Central tenant creation fixes domains to subdomains of this suffix
    | (e.g. acme.localhost). Tenant identity always comes from the
    | central `tenant_domains` registry — never from the suffix alone.
    |
    */

    'tenant_domain_suffix' => env('TENANT_DOMAIN_SUFFIX', 'localhost'),

    /*
    |--------------------------------------------------------------------------
    | Tenant Storage Root
    |--------------------------------------------------------------------------
    |
    | Root directory holding per-tenant files. Operational SQLite databases are
    | created at {root}/{tenantUlid}/{databaseUlid}.sqlite. Every path segment
    | is derived from ULIDs only — never from request input (Spec §11, §27).
    |
    */

    'storage_path' => env('TENANTS_STORAGE_PATH', storage_path('app/tenants')),

    /*
    |--------------------------------------------------------------------------
    | MySQL Provisioning Connection
    |--------------------------------------------------------------------------
    |
    | Server-level connection used to CREATE/DROP tenant MySQL databases. This
    | connection must be able to create schemas, accounts and schema grants;
    | tenant credentials themselves
    | are always read from the central `tenant_databases` registry.
    |
    */

    'provisioning_connection' => env('TENANT_DB_PROVISIONING_CONNECTION', 'mysql'),
    'mysql_user_host' => env('TENANT_DB_USER_HOST', 'localhost'),

    /*
    |--------------------------------------------------------------------------
    | Tenant Database Name Prefix
    |--------------------------------------------------------------------------
    |
    | Generated (never request-derived) tenant MySQL schema names are composed
    | as {alphanumericPrefix}{tenantUlid}{resourceUlid}, within 64 characters.
    |
    */

    'database_name_prefix' => env('TENANT_DB_PREFIX', 'tenant_'),

    /*
    |--------------------------------------------------------------------------
    | Migration Paths
    |--------------------------------------------------------------------------
    |
    | Migration directories per tenancy context. `primary` and `operational`
    | migrations are run against dynamically configured connections.
    |
    */

    'migration_paths' => [
        'central' => 'database/migrations/central',
        'primary' => 'database/migrations/primary',
        'operational' => 'database/migrations/operational',
    ],

];
