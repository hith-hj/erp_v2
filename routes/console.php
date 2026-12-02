<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('notes:remind')->everyMinute()->withoutOverlapping(10);

Schedule::command('queue:work --tries=3 --timeout=120 --max-time=300 --stop-when-empty')
    ->everyThirtySeconds()
    ->withoutOverlapping(10)
    ->appendOutputTo(storage_path('logs/queue-worker.log'))
    ->runInBackground();
