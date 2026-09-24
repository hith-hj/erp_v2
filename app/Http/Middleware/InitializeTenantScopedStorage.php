<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Tenancy\TenantAwareStorageManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Scope the `local` / `public` disk roots to the current tenancy context
 * (Step 12.6).
 *
 * Runs after IdentifyTenant and before tenant auth. Registered a second time
 * *after* InitializeOperationalDatabase on operational routes, where it
 * re-roots the same disks under `databases/{dsUlid}/` (Spec §36).
 */
final class InitializeTenantScopedStorage
{
    public function __construct(
        private TenantAwareStorageManager $storage,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->storage->apply();

        return $next($request);
    }
}
