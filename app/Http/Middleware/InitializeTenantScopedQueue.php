<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Tenancy\TenantAwareQueue;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Make sure the tenant-aware queue payload hook is active for this request
 * (Step 12.4).
 *
 * Actual registration happens once per process in
 * {@see \App\Providers\TenancyServiceProvider::boot()} — this middleware only
 * (re-)asserts it, which matters when a queue dispatcher is created lazily
 * after boot. Registration is idempotent, and the hook reads the *current*
 * request-scoped context each time it runs.
 */
final class InitializeTenantScopedQueue
{
    public function __construct(
        private TenantAwareQueue $queue,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->queue->register();

        return $next($request);
    }
}
