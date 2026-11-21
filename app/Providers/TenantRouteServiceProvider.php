<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * Tenant route context definition (Step 11.1, 11.6, 12.7 / Spec §13, §28).
 *
 * The routes themselves live in {@see self::ROUTE_FILE}, which is loaded by
 * `routes/web.php`. This provider owns the *canonical group definition* those
 * files consume — middleware order and route-name prefix.
 *
 * Ordering is load-bearing (Spec §12, §36):
 *
 *   web
 *   tenant-host                 reject the central host
 *   tenant-identify             host → tenant_domains → Tenant
 *   tenant-primary-database     configure the `primary` connection
 *   tenant-cache                tenant/DS cache key prefix
 *   tenant-queue                tenant-aware queue dispatcher
 *   tenant-storage              tenant/DS storage roots
 *   (auth:tenant                applied by an inner group in the route file)
 *
 * The three scoped middlewares run *after* the tenant is known (so the scope
 * can be derived) and *before* tenant authentication (so every authenticated
 * action already operates inside the tenant's own cache/queue/storage scope).
 */
final class TenantRouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the tenant routes file.
     */
    public const ROUTE_FILE = __DIR__.'/../../routes/tenant.php';

    /**
     * Name prefix applied to every tenant route (`tenant.dashboard`, …).
     */
    public const NAME_PREFIX = 'tenant.';

    /**
     * Middleware chain for the tenant context, in execution order.
     *
     * `clear-tenancy-context` is outermost so it unwinds last and drops every
     * trace of the tenant once the response exists (Spec §36, Step 15.14).
     *
     * @var array<int, string>
     */
    public const MIDDLEWARE = [
        'clear-tenancy-context',
        'web',
        'tenant-host',
        'tenant-identify',
        'tenant-primary-database',
        \App\Http\Middleware\SetTenantLocale::class,
        'scoped-cache',
        'scoped-queue',
        'scoped-storage',
        \App\Http\Middleware\EnsureTenantUserActive::class,
    ];

    /**
     * Route loading is performed by `routes/web.php` (Step 11.1).
     */
    public function boot(): void {}
}
