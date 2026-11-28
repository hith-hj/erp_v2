<?php

declare(strict_types=1);

use App\Services\Monitoring\TelescopeQueryWatcher;
use Laravel\Telescope\Http\Middleware\Authorize;
use Laravel\Telescope\Watchers;

return [
    'enabled' => env('TELESCOPE_ENABLED', env('APP_ENV') === 'local'),
    'path' => 'telescope',
    'driver' => 'database',
    'storage' => [
        'database' => [
            'connection' => 'telescope',
            'chunk' => 1000,
        ],
    ],
    // Telescope's recording switch uses the application cache before route middleware runs.
    'middleware' => ['clear-tenancy-context', 'web', 'central-host', 'auth:central', Authorize::class],
    'ignore_paths' => ['telescope*', 'system-monitoring', 'up', 'login', 'logout', '*/handoff', 'api/v1/app-setup/*'],
    'ignore_commands' => ['monitoring:collect', 'telescope:*'],
    'watchers' => [
        Watchers\ExceptionWatcher::class => true,
        Watchers\JobWatcher::class => true,
        Watchers\RequestWatcher::class => true,
        TelescopeQueryWatcher::class => [
            'enabled' => true,
            'ignore_packages' => true,
            'slow' => 100,
        ],
    ],
];
