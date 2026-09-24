<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\TenantException;
use App\Models\Central\TenantDomain;
use App\Services\Database\PrimaryDatabaseManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pin the session store to the current context (Step 8.2).
 *
 * Registered as *global* middleware (bootstrap/app.php) so it always runs
 * before the session middleware of the `web` group: at that point the central
 * host serves `central_sessions` and any tenant host serves `tenant_sessions`.
 * Selecting the store this early is what makes the two session contexts
 * physically separate — no request can read or write the other context's rows.
 *
 * The tenant context must be resolved from the central registry before the
 * session starts because Laravel may evaluate auth middleware before custom
 * route middleware. The central database is already available at this point.
 * Tenant sessions still use the central connection; only the primary model
 * connection is initialized here.
 */
final class ConfigureSessionContext
{
    public const CONTEXT_CENTRAL = 'central';

    public const CONTEXT_TENANT = 'tenant';

    public function __construct(private PrimaryDatabaseManager $primaryDatabases) {}

    /**
     * The session context for the given host.
     */
    public static function contextFor(?string $host): string
    {
        return is_central_host($host) ? self::CONTEXT_CENTRAL : self::CONTEXT_TENANT;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $context = self::contextFor($request->getHost());

        config([
            'session.table' => config('session.tables.'.$context),
            'session.connection' => config('session.connections.'.$context),
        ]);

        if ($context === self::CONTEXT_TENANT) {
            $this->initializeTenantPrimaryConnection($request);
        }

        return $next($request);
    }

    private function initializeTenantPrimaryConnection(Request $request): void
    {
        $tenant = TenantDomain::query()
            ->where('domain', normalize_host($request->getHost()))
            ->first()
            ?->tenant;

        if ($tenant === null || ! $tenant->canAuthenticate()) {
            return;
        }

        try {
            $this->primaryDatabases->initialize($tenant);
        } catch (TenantException) {
            abort(503, 'The tenant primary database is unavailable.');
        }
    }
}
