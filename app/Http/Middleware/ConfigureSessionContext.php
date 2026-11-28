<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Central\TenantDomain;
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
 * versus any tenant host. The host's tenant identifier is resolved on the central
 * connection before session reading to enforce session ownership. Authentication
 * status checks and dynamic primary connection setup remain in route middleware.
 */
final class ConfigureSessionContext
{
    public const CONTEXT_CENTRAL = 'central';

    public const CONTEXT_TENANT = 'tenant';

    public const TENANT_ID_ATTRIBUTE = 'tenancy.session_tenant_id';

    public const TENANT_HOST_ATTRIBUTE = 'tenancy.session_tenant_host';

    /**
     * The session context for the given host.
     */
    public static function contextFor(?string $host): string
    {
        return is_central_host($host) || is_platform_host($host) ? self::CONTEXT_CENTRAL : self::CONTEXT_TENANT;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $host = normalize_host($request->getHost());
        $context = self::contextFor($host);

        // Session reads happen before tenant route middleware. Resolve ownership
        // from the host now and keep it on the request through session saving.
        $tenantHost = $context === self::CONTEXT_TENANT ? $host : null;
        $tenantId = $tenantHost === null ? null : TenantDomain::query()->where('domain', $tenantHost)->value('tenant_id');
        $request->attributes->set(self::TENANT_HOST_ATTRIBUTE, $tenantHost);
        $request->attributes->set(self::TENANT_ID_ATTRIBUTE, $tenantId);

        config([
            'session.table' => config('session.tables.'.$context),
            'session.connection' => config('session.connections.'.$context),
        ]);

        if (config('session.driver') === 'database') {
            app('session')->forgetDrivers();
            app()->forgetInstance('session.store');
        }

        return $next($request);
    }
}
