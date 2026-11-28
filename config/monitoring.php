<?php

declare(strict_types=1);

return [
    'request_metrics' => env('MONITORING_REQUEST_METRICS', true),
    'request_metrics_path' => storage_path('app/private/monitoring/requests'),
];
