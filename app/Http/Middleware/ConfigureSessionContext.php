<?php

declare(strict_types=1);

namespace App\Http\Middleware;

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
 * Only the host is consulted; no tenant lookup is performed here, so this stays
 * cheap and cannot fail before tenant resolution.
 */
final class ConfigureSessionContext
{
    public const CONTEXT_CENTRAL = 'central';

    public const CONTEXT_TENANT = 'tenant';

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

        return $next($request);
    }
}
