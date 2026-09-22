<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Models\Central\TenantDatabase;

/**
 * Request-scoped data-source context.
 *
 * Holds the currently selected operational TenantDatabase for the request.
 * Registered as a singleton-per-request in TenancyServiceProvider.
 */
final class DataSourceContext
{
    private ?TenantDatabase $dataSource = null;

    public function setDataSource(TenantDatabase $dataSource): void
    {
        $this->dataSource = $dataSource;
    }

    public function dataSource(): ?TenantDatabase
    {
        return $this->dataSource;
    }

    public function hasDataSource(): bool
    {
        return $this->dataSource !== null;
    }

    public function clear(): void
    {
        $this->dataSource = null;
    }
}
