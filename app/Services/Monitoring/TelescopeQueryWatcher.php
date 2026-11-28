<?php

declare(strict_types=1);

namespace App\Services\Monitoring;

use Laravel\Telescope\Watchers\QueryWatcher;

final class TelescopeQueryWatcher extends QueryWatcher
{
    public function replaceBindings($event): string
    {
        return $event->sql;
    }
}
