<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantAwareCacheManager;
use App\Services\Tenancy\TenantAwareStorageManager;
use App\Services\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tear the tenancy scope down once the response has been produced
 * (Step 15.14 / Spec §36 "… -> context cleared", §22).
 *
 * Placed *outermost* in both route groups so it unwinds last: the request
 * itself always sees a fully resolved scope, and the process is left holding
 * no tenant state afterwards. This is what keeps a long-lived runtime (Octane,
 * `queue:work`, and the in-process test harness) from ever inheriting the
 * previous request's tenant — the next request starts from the central scope.
 *
 * A `try/finally` means the scope is dropped even when the request fails.
 */
final class ClearTenancyContext
{
    public function __construct(
        private TenantContext $tenantContext,
        private OperationalDatabaseContext $operationalDatabaseContext,
        private TenantAwareCacheManager $cache,
        private TenantAwareStorageManager $storage,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            return $next($request);
        } finally {
            $this->tenantContext->clear();
            $this->operationalDatabaseContext->clear();

            // With both contexts empty these re-apply the *central* scope, so
            // the cache prefix returns to `central:` and the storage disks
            // return to their canonical roots (Spec §36 "Central context").
            $this->cache->apply();
            $this->storage->apply();
        }
    }
}
