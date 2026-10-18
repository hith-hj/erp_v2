<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reject the central host on tenant routes (Step 7.2).
 *
 * Runs before IdentifyTenant so a central-host request can never be resolved
 * as a tenant.
 */
final class EnsureTenantHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (is_central_host($request->getHost()) || is_platform_host($request->getHost())) {
            abort(404);
        }

        return $next($request);
    }
}
