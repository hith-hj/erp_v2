<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Monitoring\RequestMetrics;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class RecordRequestMetrics
{
    private const DURATION = 'monitoring.request_duration_ms';

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('monitoring.request_metrics')) {
            return $next($request);
        }

        $startedAt = hrtime(true);

        try {
            return $next($request);
        } finally {
            $request->attributes->set(self::DURATION, (int) ceil((hrtime(true) - $startedAt) / 1_000_000));
        }
    }

    public function terminate(Request $request, Response $response): void
    {
        $duration = $request->attributes->get(self::DURATION);
        $route = $request->route()?->getName();

        if ($duration === null || $route === null) {
            return;
        }

        try {
            app(RequestMetrics::class)->record(
                $route,
                $response->isServerError(),
                $duration,
                now()->timestamp,
                $request->attributes->get(RequestMetrics::SESSION_UPDATE_DURATION),
            );
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
