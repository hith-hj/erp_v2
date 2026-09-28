<?php

declare(strict_types=1);

use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantContext;

if (! function_exists('normalize_host')) {
    /**
     * Normalize a request host for registry lookups.
     *
     * Hosts are compared in lowercase without port or trailing dot. Normalizing
     * (rather than trusting) the request host keeps tenant resolution immune to
     * case/port/dot variants (Spec §12, §27).
     */
    function normalize_host(?string $host): string
    {
        if ($host === null) {
            return '';
        }

        $host = mb_strtolower(trim($host));

        if (str_contains($host, ':')) {
            $host = (string) mb_strstr($host, ':', true);
        }

        return rtrim($host, '.');
    }
}

if (! function_exists('central_host')) {
    /**
     * The configured central admin host (never derived from request input).
     */
    function central_host(): string
    {
        return normalize_host((string) config('app.central_host', config('tenancy.central_host', 'admin.localhost')));
    }
}

if (! function_exists('is_central_host')) {
    /**
     * Whether the given host is the configured central admin host.
     */
    function is_central_host(?string $host): bool
    {
        $normalized = normalize_host($host);

        return $normalized !== '' && $normalized === central_host();
    }
}

if (! function_exists('tenants_storage_path')) {
    /**
     * Absolute path inside the per-tenant storage root.
     *
     * All segments are expected to be framework-generated identifiers (ULIDs),
     * never raw request input (Spec §11, §36).
     */
    function tenants_storage_path(string ...$segments): string
    {
        $root = (string) config('tenancy.storage_path', storage_path('app/tenants'));

        if ($segments === []) {
            return $root;
        }

        return $root.DIRECTORY_SEPARATOR.implode(DIRECTORY_SEPARATOR, $segments);
    }
}

if (! function_exists('tenant')) {
    /**
     * Get the current request-scoped tenant.
     */
    function tenant(): ?Tenant
    {
        return app(TenantContext::class)->tenant();
    }
}

if (! function_exists('operationalDatabase')) {
    /**
     * Get the currently selected operational database.
     */
    function operationalDatabase(): ?TenantDatabase
    {
        return app(OperationalDatabaseContext::class)->operationalDatabase();
    }
}
