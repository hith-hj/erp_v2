<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

final class TenantRouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the tenant routes file.
     */
    protected string $tenantRouteFile = __DIR__.'/../../routes/tenant.php';

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Phase 9.6+: Load tenant routes with tenant middleware group
        // (EnsureTenantHost, IdentifyTenant, InitializePrimaryDatabase,
        // auth:tenant). Currently routes are loaded via routes/web.php.
    }
}
