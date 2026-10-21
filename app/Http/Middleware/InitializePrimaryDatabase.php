<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\TenantException;
use App\Services\Database\TenantConnectionManager;
use App\Services\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Configure the dynamic `primary` connection for the current tenant
 * (Step 7.4). Must run *after* IdentifyTenant.
 *
 * Fails closed with 503 when the tenant has no usable primary database — the
 * application never falls back to another tenant's database (Spec §27).
 */
final class InitializePrimaryDatabase
{
    public function __construct(
        private TenantConnectionManager $connections,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = app(TenantContext::class)->tenant();

        if ($tenant === null) {
            abort(503, __('Tenant context has not been resolved.'));
        }

        try {
            $this->connections->initializeTenant($tenant);
        } catch (TenantException) {
            abort(503, __('The tenant primary database is unavailable.'));
        }

        return $next($request);
    }
}
