<?php

declare(strict_types=1);

namespace App\Providers;

use App\Http\Middleware\ClearTenancyContext;
use App\Http\Middleware\ConnectOperationalDatabase;
use App\Http\Middleware\EnsureCentralHost;
use App\Http\Middleware\EnsureFeature;
use App\Http\Middleware\EnsureTenantHost;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\InitializePrimaryDatabase;
use App\Http\Middleware\InitializeTenantScopedCache;
use App\Http\Middleware\InitializeTenantScopedQueue;
use App\Http\Middleware\InitializeTenantScopedStorage;
use App\Http\Middleware\RequireOperationalDatabase;
use App\Models\Central\TenantDatabase;
use App\Models\Operational\Material;
use App\Models\Primary\User as PrimaryUser;
use App\Policies\MaterialPolicy;
use App\Policies\TenantDatabasePolicy;
use App\Services\Database\TenantConnectionFactory;
use App\Services\Database\TenantConnectionManager;
use App\Services\Plans\FeatureChecker;
use App\Services\Plans\PlanResolver;
use App\Services\Plans\SubscriptionManager;
use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantAwareCacheManager;
use App\Services\Tenancy\TenantAwareQueue;
use App\Services\Tenancy\TenantAwareStorageManager;
use App\Services\Tenancy\TenantContext;
use App\Services\Tenancy\TenantSessionHandler;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class TenancyServiceProvider extends ServiceProvider
{
    /**
     * Route middleware aliases registered for the central/tenant route groups.
     *
     * Ordering is enforced by the route groups
     * ({@see CentralRouteServiceProvider::MIDDLEWARE} /
     * {@see TenantRouteServiceProvider::MIDDLEWARE}, Spec §12, §36):
     *
     * `clear-tenancy-context` is always **first**, so it unwinds last and the
     * process is left tenant-free after every request (Spec §36 "context
     * cleared", Step 15.14).
     *
     * central:  clear-tenancy-context, web, central-host, scoped-cache/queue/
     *           storage, auth:central
     * tenant:   clear-tenancy-context, web, tenant-host, tenant-identify,
     *           tenant-primary-database, scoped-cache/queue/storage, auth:tenant,
     *           require-operational-database, open-operational-database, then the three
     *           scoped middlewares again so they re-scope to include the
     *           operational database.
     */
    public const MIDDLEWARE_ALIASES = [
        'clear-tenancy-context' => ClearTenancyContext::class,
        'central-host' => EnsureCentralHost::class,
        'tenant-host' => EnsureTenantHost::class,
        'tenant-identify' => IdentifyTenant::class,
        'tenant-primary-database' => InitializePrimaryDatabase::class,
        'scoped-cache' => InitializeTenantScopedCache::class,
        'scoped-queue' => InitializeTenantScopedQueue::class,
        'scoped-storage' => InitializeTenantScopedStorage::class,
        'require-operational-database' => RequireOperationalDatabase::class,
        'open-operational-database' => ConnectOperationalDatabase::class,
        // `feature:reporting.export` gates a route on the tenant's resolved
        // plan (template + overrides + live extensions), so a capability can
        // open a route without the tenant leaving its plan.
        'feature' => EnsureFeature::class,
    ];

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Phase 3 — Context services (request-scoped)
        $this->app->scoped(TenantContext::class, fn () => new TenantContext());
        $this->app->scoped(OperationalDatabaseContext::class, fn () => new OperationalDatabaseContext());

        // Dynamic tenancy connections (request-scoped). The factory is stateless
        // and shared; the manager holds the request's connection bindings.
        $this->app->singleton(TenantConnectionFactory::class);
        $this->app->scoped(TenantConnectionManager::class, fn ($app) => new TenantConnectionManager(
            $app['config'],
            $app['db'],
            $app->make(TenantConnectionFactory::class),
        ));

        // Phase 12 — Tenant-aware cache / storage scope setters. Request-scoped
        // (Step 12.7): the scope is derived from the request's contexts and the
        // prefix/root is recomputed on every apply().
        $this->app->scoped(TenantAwareCacheManager::class, fn ($app) => new TenantAwareCacheManager(
            $app['config'],
            $app['cache'],
            $app->make(TenantContext::class),
            $app->make(OperationalDatabaseContext::class),
        ));

        $this->app->scoped(TenantAwareStorageManager::class, fn ($app) => new TenantAwareStorageManager(
            $app['config'],
            $app['filesystem'],
            $app->make(TenantContext::class),
            $app->make(OperationalDatabaseContext::class),
        ));

        // Phase 12 — Tenant-aware queue (Step 12.7). Registered as an
        // application *singleton*: the static payload hook and the queue event
        // listeners must be installed exactly once per process. The service
        // resolves the request-scoped contexts lazily on every access so a
        // long-lived worker can never reuse a previous job's tenant.
        $this->app->singleton(TenantAwareQueue::class, fn ($app) => new TenantAwareQueue($app, $app['queue']));

        // Plan resolution is request-scoped: the resolver memoises each tenant's
        // effective plan for the life of the request, and a long-lived worker
        // must not carry one tenant's resolved limits into the next request.
        $this->app->scoped(PlanResolver::class);
        $this->app->scoped(SubscriptionManager::class);

        // Feature gating is request-scoped for the same reason: it holds the
        // resolver, and sharing it keeps route middleware and Blade reading one
        // memo rather than two independently-built plans.
        $this->app->scoped(FeatureChecker::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (config('database.default') === 'central') {
            $this->loadMigrationsFrom(base_path(config('tenancy.migration_paths.central')));
        }

        // Phase 7 — Tenant/central middleware aliases (Steps 7.1–7.6).
        foreach (self::MIDDLEWARE_ALIASES as $alias => $middleware) {
            $this->app['router']->aliasMiddleware($alias, $middleware);
        }

        $this->registerTenantAwareSessions();

        $this->registerAuthorization();

        // Phase 12 (Step 12.3) — tenant identity travels with every queued job
        // payload. Registered once per process so it is active for both web
        // requests and queue workers (Spec §36 "Queue worker bootstrap").
        $this->app->make(TenantAwareQueue::class)->register();

        // Phase 11.6 / Phase 12.7 — the central/tenant route groups are defined
        // by CentralRouteServiceProvider::MIDDLEWARE and
        // TenantRouteServiceProvider::MIDDLEWARE, and loaded from
        // routes/web.php. Phase 14 adds the central-to-tenant handoff.
    }

    /**
     * Swap the session handler for one that records the owning tenant.
     *
     * Register a custom database driver so Laravel actually uses our handler.
     * Registered unconditionally: the handler is only ever resolved when the
     * database session driver is selected, so a deployment using `array` or
     * `redis` never instantiates this — and a test that switches the driver at
     * runtime still gets tenant attribution.
     */
    private function registerTenantAwareSessions(): void
    {
        $this->app['session']->extend('database', function ($app) {
            return new TenantSessionHandler(
                $app['db']->connection((string) config('session.connection')),
                (string) config('session.table'),
                (int) config('session.lifetime'),
                $app,
            );
        });
    }

    /**
     * Tenant-local RBAC gates (Step 8.4 / Spec §15).
     *
     * `select-database` is intentionally *not* bypassed for admins: operational
     * database access always requires an explicit `user_database_access`
     * grant (Spec §16, §27). Database verbs can be delegated individually;
     * User and role administration is admin-only.
     */
    private function registerAuthorization(): void
    {
        Gate::define('notifications.view', fn ($user): bool => $user instanceof PrimaryUser && $user->is_active && ! $user->trashed());
        Gate::define('notes.view', fn ($user): bool => $user instanceof PrimaryUser && $user->is_active && ! $user->trashed());
        Gate::define('customer-orders.review', fn ($user): bool => $user instanceof PrimaryUser && $user->is_active && ! $user->trashed() && $user->hasPermission('customer-orders.review'));
        foreach (['customer-app.view', 'customer-app.create'] as $ability) {
            Gate::define($ability, fn ($user): bool => $user instanceof PrimaryUser
                && $user->is_active && ! $user->trashed()
                && app(\App\Services\Tenancy\CustomerAppAccess::class)->partnerId($user, operationalDatabase()?->id) !== null);
        }

        // This boundary cannot be delegated through direct or wildcard grants.
        Gate::define('access-archived-data', fn ($user): bool => $user instanceof PrimaryUser
            && $user->is_active && ! $user->trashed() && $user->hasRole('admin'));

        foreach (['databases.archive', 'databases.restore', 'databases.download'] as $ability) {
            Gate::define($ability, fn ($user): bool => Gate::forUser($user)->allows('access-archived-data'));
        }

        foreach (\App\Enums\ReferenceResource::cases() as $resource) {
            foreach (['view', 'create', 'update', 'delete', 'export'] as $verb) {
                $ability = $resource->value.'.'.$verb;
                Gate::define($ability, fn ($user): bool => $user instanceof PrimaryUser
                    && $user->is_active && ! $user->trashed() && $user->hasPermission($ability));
            }
        }
        foreach ([
            'accounting.view', 'accounting.allocate', 'accounting.pay', 'accounting.receive', 'accounting.contribute', 'accounting.withdraw', 'accounting.reverse', 'accounting.update-capital', 'accounting.export',
            'partner-finance.view', 'partner-finance.receive', 'partner-finance.pay', 'partner-finance.reverse',
            'ledgers.view', 'ledgers.export', 'budgets.view', 'budgets.create', 'budgets.delete', 'budgets.export', 'material-reports.view', 'material-reports.export',
            'material-prices.view', 'material-prices.create', 'material-prices.update', 'material-prices.delete',
            'materials.export', 'inventories.export', 'cashiers.export',
            'users.export', 'feedback.view', 'feedback.create',
            'documents.view', 'documents.create', 'documents.update', 'documents.delete', 'documents.save', 'documents.pay', 'documents.check', 'documents.audit', 'documents.return', 'documents.refund', 'documents.apply-credit', 'documents.correct', 'documents.export',
            'manufacturing.view', 'manufacturing.create-recipe', 'manufacturing.delete-recipe', 'manufacturing.create', 'manufacturing.post', 'manufacturing.reverse', 'manufacturing.delete', 'manufacturing.export',
            'cashiers.view',
            'cashiers.create',
            'cashiers.update',
            'cashiers.delete',
            'cashiers.set-default',
            'cash-postings.view',
            'cash-postings.deposit',
            'cash-postings.withdrawal',
            'cash-postings.transfer',
            'cash-postings.reverse',
            'currencies.change-rate', 'currencies.set-default',
            'inventories.view', 'inventories.create', 'inventories.update', 'inventories.delete', 'inventories.set-default', 'inventories.assign',
            'stock.view', 'stock.receipt', 'stock.withdrawal', 'stock.transfer', 'stock.reverse',
        ] as $ability) {
            Gate::define($ability, fn ($user): bool => $user instanceof PrimaryUser
                && $user->is_active && ! $user->trashed() && $user->hasPermission($ability));
        }

        foreach (\App\Models\Primary\Permission::NAMES as $ability) {
            if (str_starts_with($ability, 'documents.sale.') || str_starts_with($ability, 'documents.purchase.')) {
                Gate::define($ability, fn ($user): bool => $user instanceof PrimaryUser
                    && $user->is_active && ! $user->trashed() && $user->hasPermission($ability));
            }
        }

        foreach (['inventories' => 'stock', 'cashiers' => 'cash-postings', 'materials' => 'materials'] as $parent => $history) {
            Gate::define($parent.'.browse', fn ($user): bool => $user instanceof PrimaryUser && $user->is_active && ! $user->trashed()
                && ($user->hasPermission($parent.'.view') || $user->hasPermission($history.'.view')));
        }
        Gate::define('balance-reports.view', fn ($user): bool => $user instanceof PrimaryUser
            && $user->is_active && ! $user->trashed()
            && ($user->hasPermission('accounting.view') || ($user->hasPermission('partners.view') && $user->hasPermission('partner-finance.view'))));
        Gate::policy(Material::class, MaterialPolicy::class);
        Gate::policy(TenantDatabase::class, TenantDatabasePolicy::class);

        Gate::define(
            'select-database',
            fn ($user, TenantDatabase $database): bool => Gate::forUser($user)->allows('select', $database)
        );

        Gate::define(
            'manage-users',
            fn ($user): bool => $user instanceof PrimaryUser && $user->is_active && ! $user->trashed() && $user->hasRole('admin')
        );

        foreach (['settings.view', 'settings.update'] as $ability) {
            Gate::define($ability, fn ($user): bool => $user instanceof PrimaryUser
                && $user->is_active && ! $user->trashed()
                && ($user->hasRole('admin') || $user->hasPermission($ability)));
        }

        foreach (['view' => 'viewAny', 'create' => 'create', 'copy' => 'copy', 'select' => 'selectAny', 'manage-access' => 'manageAccess'] as $verb => $method) {
            Gate::define('databases.'.$verb, fn ($user): bool => Gate::forUser($user)->allows($method, TenantDatabase::class));
        }

        // Keep route and view ability names stable while policies own decisions.
        foreach (['view' => 'viewAny', 'create' => 'create', 'update' => 'update', 'delete' => 'delete'] as $verb => $method) {
            Gate::define('materials.'.$verb, fn ($user): bool => Gate::forUser($user)->allows($method, Material::class));
        }

        // Database deletion is not a tenant operation.
        Gate::before(function (mixed $user, string $ability): ?bool {
            if ($ability === 'databases.delete') {
                return false;
            }

            return null;
        });
    }
}
