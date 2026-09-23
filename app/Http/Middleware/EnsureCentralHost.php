<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restrict a route group to the configured central admin host (Step 7.1).
 *
 * Tenant hosts are rejected with a 404 so central routes are never exposed on
 * a tenant hostname.
 */
final class EnsureCentralHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! is_central_host($request->getHost())) {
            abort(404);
        }

        return $next($request);
    }
}
