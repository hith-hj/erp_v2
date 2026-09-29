<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\OperationalRecordChanged;
use App\Services\Tenancy\TenantAwareCacheManager;

/**
 * Drop cached reads of a record that has just changed.
 *
 * The first of the two listeners on {@see OperationalRecordChanged}, and the
 * reason the event exists: keeping a derived cache honest without the write
 * path having to know a cache exists.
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

        $this->cache->forget($key);
    }
}
