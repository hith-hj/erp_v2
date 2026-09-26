<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pin the session store to the current context, before the session starts.
 *
 * Central admins and tenant users use **different session tables**
 * (`central_sessions` / `tenant_sessions`), so the store must be selected before
 * the `web` group's session middleware runs — otherwise the framework would read
 * and write the wrong table and no user session could be fetched. This middleware
 * is therefore registered as *global* middleware in bootstrap/app.php, ahead of
 * `web`.
 *
 * Which table applies is decided **purely by the request host** — central host
 * versus any tenant host. It deliberately does not resolve the tenant or touch
 * the dynamic `primary` connection: that is `tenant-identify` +
 * `tenant-primary-database`'s job in the route group, and doing it here as well
 * meant resolving the same tenant twice and binding the same connection twice on
 * every tenant request. Both session tables also live on the `central`
 * connection (see config/session.php), so this decision needs no database at all.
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
