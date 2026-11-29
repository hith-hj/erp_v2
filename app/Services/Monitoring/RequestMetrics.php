<?php

declare(strict_types=1);

namespace App\Services\Monitoring;

use Closure;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use RuntimeException;

final class RequestMetrics
{
    public const SESSION_UPDATE_DURATION = 'monitoring.tenant_session_update_ms';

    private const GROUPS = [
        'dashboard' => ['tenant.dashboard', 'tenant.dashboard.*'],
        'documents' => ['tenant.documents.*'],
        'inventory' => ['tenant.inventories.*', 'tenant.stock.*'],
        'ledgers' => ['tenant.ledgers.*', 'tenant.balance-reports.*'],
    ];

    private const BUCKETS_MS = [10, 25, 50, 100, 200, 300, 500, 750, 1000, 1500, 2000, 3000, 5000, 10000, 30000, 60000];

    public function __construct(private Filesystem $files) {}

    public function record(string $route, bool $serverError, int $durationMs, int $timestamp, ?int $sessionUpdateMs = null): void
    {
        foreach (self::GROUPS as $group => $patterns) {
            if (Str::is($patterns, $route)) {
                $this->increment($group, $serverError, $durationMs, intdiv($timestamp, 60), $sessionUpdateMs);

                return;
            }
        }
    }

    public function summarize(int $timestamp): array
    {
        $minute = intdiv($timestamp, 60);
        $totals = array_fill_keys(array_keys(self::GROUPS), ['errors' => 0, 'buckets' => [], 'session_updates' => []]);

        for ($previous = $minute - 60; $previous < $minute; $previous++) {
            $path = $this->path($previous);
            if (! $this->files->exists($path)) {
                continue;
            }

            $counts = $this->locked($path, LOCK_SH, fn () => $this->files->json($path, flags: JSON_THROW_ON_ERROR));
            foreach ($counts as $group => $values) {
                $totals[$group]['errors'] += $values['errors'];
                foreach ($values['buckets'] as $bucket => $count) {
                    $totals[$group]['buckets'][$bucket] = ($totals[$group]['buckets'][$bucket] ?? 0) + $count;
                }
                foreach ($values['session_updates'] ?? [] as $bucket => $count) {
                    $totals[$group]['session_updates'][$bucket] = ($totals[$group]['session_updates'][$bucket] ?? 0) + $count;
                }
            }
        }

        $this->prune($minute - 120);

        return array_map(fn (array $values) => $this->statistics($values), $totals);
    }

    private function bucket(int $durationMs): int
    {
        foreach (self::BUCKETS_MS as $index => $upperBound) {
            if ($durationMs <= $upperBound) {
                return $index;
            }
        }

        return count(self::BUCKETS_MS);
    }

    private function increment(string $group, bool $serverError, int $durationMs, int $minute, ?int $sessionUpdateMs): void
    {
        $bucket = $this->bucket($durationMs);
        $sessionBucket = $sessionUpdateMs === null ? null : $this->bucket($sessionUpdateMs);
        $path = $this->path($minute);
        $this->files->ensureDirectoryExists(dirname($path), 0700);
        $this->locked($path, LOCK_EX, function () use ($path, $group, $bucket, $serverError, $sessionBucket): void {
            $counts = $this->files->exists($path) ? $this->files->json($path, flags: JSON_THROW_ON_ERROR) : [];
            $values = $counts[$group] ?? ['errors' => 0, 'buckets' => []];
            $values['errors'] += (int) $serverError;
            $values['buckets'][$bucket] = ($values['buckets'][$bucket] ?? 0) + 1;
            if ($sessionBucket !== null) {
                $values['session_updates'][$sessionBucket] = ($values['session_updates'][$sessionBucket] ?? 0) + 1;
            }
            $counts[$group] = $values;
            $this->files->replace($path, json_encode($counts, JSON_THROW_ON_ERROR), 0600);
        });
    }

    private function statistics(array $values): array
    {
        $requests = array_sum($values['buckets']);
        [$p95Ms, $overflow] = $this->percentile($values['buckets'], $requests);
        $sessionWrites = array_sum($values['session_updates']);
        [$sessionP95Ms, $sessionOverflow] = $this->percentile($values['session_updates'], $sessionWrites);

        return [
            'requests' => $requests,
            'error_rate' => $requests > 0 ? 100 * $values['errors'] / $requests : null,
            'p95_ms' => $p95Ms,
            'p95_overflow' => $overflow,
            'session_updates' => $sessionWrites,
            'session_p95_ms' => $sessionP95Ms,
            'session_p95_overflow' => $sessionOverflow,
        ];
    }

    /** @return array{?int, bool} The p95 bucket boundary and whether it overflowed. */
    private function percentile(array $buckets, int $samples): array
    {
        $rank = (int) ceil($samples * 0.95);
        ksort($buckets, SORT_NUMERIC);
        foreach ($buckets as $bucket => $count) {
            $rank -= $count;
            if ($rank <= 0) {
                return [self::BUCKETS_MS[$bucket] ?? max(self::BUCKETS_MS), ! isset(self::BUCKETS_MS[$bucket])];
            }
        }

        return [null, false];
    }

    private function path(int $minute): string
    {
        return config('monitoring.request_metrics_path').'/'.$minute.'.json';
    }

    private function locked(string $path, int $operation, Closure $callback): mixed
    {
        // Keep the lock on a stable file while the snapshot itself is replaced atomically.
        $lock = fopen($path.'.lock', 'c+b');
        if ($lock === false) {
            throw new RuntimeException('Could not open the request metrics lock.');
        }

        try {
            if (! flock($lock, $operation)) {
                throw new RuntimeException('Could not lock the request metrics file.');
            }

            return $callback();
        } finally {
            fclose($lock);
        }
    }

    private function prune(int $before): void
    {
        foreach ($this->files->glob(dirname($this->path($before)).'/*.json*') as $path) {
            if (preg_match('/^(\d+)\.json(?:\.lock)?$/D', basename($path), $matches) && (int) $matches[1] < $before) {
                $this->files->delete($path);
            }
        }
    }
}
