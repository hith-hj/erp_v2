<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Monitoring\SystemMonitoring;
use App\Services\Tenancy\TenantAwareCacheManager;
use Illuminate\Console\Command;

final class CollectSystemMonitoring extends Command
{
    protected $signature = 'monitoring:collect';

    protected $description = 'Collect the Central System Monitoring snapshot';

    public function handle(SystemMonitoring $monitoring, TenantAwareCacheManager $cache): int
    {
        $cache->apply();
        $monitoring->collect();

        return self::SUCCESS;
    }
}
