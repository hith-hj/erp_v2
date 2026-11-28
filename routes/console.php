<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

Schedule::command('notes:remind')->everyMinute()->withoutOverlapping(10);
Schedule::command('monitoring:collect')->everyMinute()->withoutOverlapping(5);

if (config('telescope.enabled')) {
    Schedule::command('telescope:prune --hours=24')->daily();
}
