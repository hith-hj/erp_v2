<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

/**
 * Central route context definition (Step 11.1, 11.6 / Spec §13, §28).
 *
 * The routes themselves live in {@see self::ROUTE_FILE}, which is loaded by
 * `routes/web.php`. This provider owns the *canonical group definition* those
 * files consume — middleware order and route-name prefix — so the ordering
 * rule ("host check before anything else") has exactly one home.
 *
 * Ordering is load-bearing: `central-host` must run first so a tenant host can
 * never reach a central route (Spec §12, §27).
 */
final class CentralRouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the central routes file.
     */
    public const ROUTE_FILE = __DIR__.'/../../routes/central.php';

    /**
     * Name prefix applied to every central route (`central.dashboard`, …).
     */
    public const NAME_PREFIX = 'central.';

    /**
     * Middleware chain for the central context, in execution order.
     *
     * `clear-tenancy-context` is outermost so it unwinds last and resets the
     * scope (Spec §36, Step 15.14). The three `scoped-*` middlewares are
     * idempotent scope setters: on the central host (no tenant) they pin the
     * cache prefix to `central:`, the queue to "no tenant identity" and the
     * storage disks to their canonical roots (Step 12.8).
     *
     * @var array<int, string>
     */
    public const MIDDLEWARE = [
        'clear-tenancy-context',
        'web',
        'central-host',
        'scoped-cache',
        'scoped-queue',
        'scoped-storage',
    ];

    /**
     * Route loading is performed by `routes/web.php` (Step 11.1).
     */
    public function boot(): void {}
}
