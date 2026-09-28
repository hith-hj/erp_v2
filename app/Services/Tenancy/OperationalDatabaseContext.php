<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Models\Central\TenantDatabase;

/**
 * Request-scoped operational database context.
 *
 * Holds the currently selected operational TenantDatabase for the request.
 * Registered as a singleton-per-request in TenancyServiceProvider.
 */
final class OperationalDatabaseContext
{
    private ?TenantDatabase $operationalDatabase = null;

    public function setOperationalDatabase(TenantDatabase $operationalDatabase): void
    {
        $this->operationalDatabase = $operationalDatabase;
    }

    public function operationalDatabase(): ?TenantDatabase
    {
        return $this->operationalDatabase;
    }

    public function hasOperationalDatabase(): bool
    {
        return $this->operationalDatabase !== null;
    }

    public function clear(): void
    {
        $this->operationalDatabase = null;
    }
}
