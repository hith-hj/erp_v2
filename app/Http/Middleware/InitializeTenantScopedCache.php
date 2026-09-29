<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Tenancy\TenantAwareCacheManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Scope the cache key prefix to the current tenancy context (Step 12.2).
 *
 * Runs after IdentifyTenant (so a tenant is known) and before tenant auth, so
 * every authenticated action already operates inside the tenant's own cache
 * namespace. Registered a second time *after* ConnectOperationalDatabase on
 * operational routes, where it re-scopes the same store to include the
 * operational database (Spec §36 "all three re-scope to include ds").
 */
final class InitializeTenantScopedCache
{
    public function __construct(
        private TenantAwareCacheManager $cache,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->cache->apply();

        return $next($request);
    }
}
