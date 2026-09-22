<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Models\Central\Tenant;

/**
 * Request-scoped tenant context.
 *
 * Holds the currently resolved Tenant for the request. Registered as a
 * singleton-per-request in TenancyServiceProvider.
 */
final class TenantContext
{
    private ?Tenant $tenant = null;

    public function setTenant(Tenant $tenant): void
    {
        $this->tenant = $tenant;
    }

    public function tenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function hasTenant(): bool
    {
        return $this->tenant !== null;
    }

    public function clear(): void
    {
        $this->tenant = null;
    }
}
