<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\OperationalRecordChanged;
use App\Services\Tenancy\TenantAwareCacheManager;
use Throwable;

/**
 * Drop cached reads of a record that has just changed.
 *
 * Keeps derived cache entries current without coupling the write path to
 * cache availability. Failures are reported without interrupting other listeners.
 *
 * Tenant-scoped for free — {@see TenantAwareCacheManager} keys every entry
 * under the current tenant and operational database, so this clears only the
 * scope it should.
 */
final class InvalidateRecordCache
{
    public function __construct(private TenantAwareCacheManager $cache) {}

    public function handle(OperationalRecordChanged $event): void
    {
        $model = $event->model;

        $key = sprintf(
            'record:%s:%s',
            $model->getMorphClass(),
            (string) $model->getKey(),
        );

        try {
            $this->cache->forget($key);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
