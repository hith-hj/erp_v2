<?php

declare(strict_types=1);

use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Services\Tenancy\DataSourceContext;
use App\Services\Tenancy\TenantContext;

if (! function_exists('tenant')) {
    /**
     * Get the current request-scoped tenant.
     */
    function tenant(): ?Tenant
    {
        return app(TenantContext::class)->tenant();
    }
}

if (! function_exists('dataSource')) {
    /**
     * Get the currently selected operational data-source.
     */
    function dataSource(): ?TenantDatabase
    {
        return app(DataSourceContext::class)->dataSource();
    }
}
