<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

final class TenancyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Phase 3+: Register TenantContext and DataSourceContext as
        // request-scoped (singleton-per-request) services.
        // Phase 4+: Register PrimaryDatabaseManager and
        // OperationalDatabaseManager as scoped services.
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Phase 7+: Register route middleware aliases:
        //   - EnsureCentralHost
        //   - EnsureTenantHost
        //   - IdentifyTenant
        //   - InitializePrimaryDatabase
        //   - EnsureDataSourceAccess
        //   - InitializeOperationalDatabase
        // Phase 8+: Register auth guards/providers.
        // Phase 11.6: Wire central/tenant route services.
    }
}
