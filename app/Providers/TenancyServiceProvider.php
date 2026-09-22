<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Database\OperationalDatabaseManager;
use App\Services\Database\PrimaryDatabaseManager;
use App\Services\Tenancy\DataSourceContext;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\ServiceProvider;

final class TenancyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Phase 3 — Context services (request-scoped)
        $this->app->scoped(TenantContext::class, fn () => new TenantContext());
        $this->app->scoped(DataSourceContext::class, fn () => new DataSourceContext());

        // Phase 4 — Database managers (request-scoped)
        $this->app->scoped(PrimaryDatabaseManager::class, fn ($app) => new PrimaryDatabaseManager($app['config'], $app['db']));
        $this->app->scoped(OperationalDatabaseManager::class, fn ($app) => new OperationalDatabaseManager($app['config'], $app['db']));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Phase 7+: Register route middleware aliases.
        // Phase 11.6: Wire central/tenant route services.
        // Phase 14: Register tenant-aware cache/queue/storage managers + middleware.
    }
}
