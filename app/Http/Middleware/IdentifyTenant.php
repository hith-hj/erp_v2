<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Central\Tenant;
use App\Models\Central\TenantDomain;
use App\Services\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolve the tenant from the request host (Step 7.3 / Spec §12).
 *
 * Algorithm: request host -> central.tenant_domains -> tenant -> verify status
 * -> TenantContext::setTenant(). Tenant identity is *only* ever derived from
 * the host: it is never read from request data.
 *
 * Unknown domain -> 404. Non-active tenant -> 403.
 */
final class IdentifyTenant
{
    /**
     * Request attribute holding the resolved tenant, used to hand the tenant
     * over to later middleware without them having to re-resolve the host.
     */
    public const TENANT_ATTRIBUTE = 'tenancy.tenant';

    /**
     * The tenant resolved for this request, if any.
     *
     * Prefers the request attribute set by this middleware and falls back to
     * the request-scoped TenantContext.
     */
    public static function tenantFrom(Request $request): ?Tenant
    {
        $tenant = $request->attributes->get(self::TENANT_ATTRIBUTE);

        if ($tenant instanceof Tenant) {
            return $tenant;
        }

        return tenant();
    }

    public function handle(Request $request, Closure $next): Response
    {
        $host = normalize_host($request->getHost());

        // Reuse session attribution only when both middleware resolved the same host.
        $tenantId = $request->attributes->get(ConfigureSessionContext::TENANT_HOST_ATTRIBUTE) === $host
            ? $request->attributes->get(ConfigureSessionContext::TENANT_ID_ATTRIBUTE)
            : TenantDomain::query()->where('domain', $host)->value('tenant_id');
        $tenant = $tenantId === null ? null : Tenant::query()->find($tenantId);

        if ($tenant === null) {
            abort(404);
        }

        if (! $tenant->canAuthenticate()) {
            abort(403, __('This tenant is not active.'));
        }

        app(TenantContext::class)->setTenant($tenant);
        $request->attributes->set(self::TENANT_ATTRIBUTE, $tenant);

        return $next($request);
    }
}
