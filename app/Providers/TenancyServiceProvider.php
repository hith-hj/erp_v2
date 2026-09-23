<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Middleware\EnsureCentralHost;
use App\Http\Middleware\EnsureDataSourceAccess;
use App\Http\Middleware\EnsureTenantHost;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\InitializeOperationalDatabase;
use App\Http\Middleware\InitializePrimaryDatabase;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\User as PrimaryUser;
use App\Services\Database\OperationalDatabaseManager;
use App\Services\Database\PrimaryDatabaseManager;
use App\Services\Tenancy\DataSourceContext;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class TenancyServiceProvider extends ServiceProvider
{
    /**
     * Route middleware aliases registered for the central/tenant route groups.
     *
     * Ordering is enforced by the route groups (Phase 11 / Step 14.7):
     * central:  web, central-host, auth:central
     * tenant:   web, tenant-host, tenant-identify, tenant-primary-database,
     *           auth:tenant, tenant-data-source, tenant-operational-database
     */
    public const MIDDLEWARE_ALIASES = [
        'central-host' => EnsureCentralHost::class,
        'tenant-host' => EnsureTenantHost::class,
        'tenant-identify' => IdentifyTenant::class,
        'tenant-primary-database' => InitializePrimaryDatabase::class,
        'tenant-data-source' => EnsureDataSourceAccess::class,
        'tenant-operational-database' => InitializeOperationalDatabase::class,
    ];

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
        // Phase 7 — Tenant/central middleware aliases (Step 7.1–7.6).
        foreach (self::MIDDLEWARE_ALIASES as $alias => $middleware) {
            $this->app['router']->aliasMiddleware($alias, $middleware);
        }

        $this->registerAuthorization();

        // Phase 11.6: Wire central/tenant route services.
        // Phase 14: Register tenant-aware cache/queue/storage managers + middleware.
    }

    /**
     * Tenant-local RBAC gates (Step 8.4 / Spec §15).
     *
     * `select-database` is intentionally *not* bypassed for admins: operational
     * data-source access always requires an explicit `user_database_access`
     * grant (Spec §16, §27). The `manage-*` abilities are administrative and are
     * granted either by permission (`databases.*`, `users.*`) or by the `admin`
     * role.
     */
    private function registerAuthorization(): void
    {
        Gate::define(
            'select-database',
            fn (PrimaryUser $user, TenantDatabase $database): bool => $user->canAccessDatabase($database)
        );

        Gate::define(
            'manage-databases',
            fn (PrimaryUser $user): bool => $user->hasPermission('databases.*')
        );

        Gate::define(
            'manage-users',
            fn (PrimaryUser $user): bool => $user->hasPermission('users.*')
        );

        Gate::before(function (mixed $user, string $ability): ?bool {
            if ($user instanceof PrimaryUser
                && str_starts_with($ability, 'manage-')
                && $user->hasRole('admin')) {
                return true;
            }

            return null;
        });
    }
}
