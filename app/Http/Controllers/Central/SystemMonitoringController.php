<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Services\Monitoring\SystemMonitoring;
use Illuminate\View\View;

final class SystemMonitoringController extends Controller
{
    public function __invoke(SystemMonitoring $monitoring): View
    {
        $snapshot = $monitoring->snapshot();
        $stale = $snapshot !== null && now()->timestamp - $snapshot['checked_at'] >= SystemMonitoring::STALE_AFTER_SECONDS;
        $fresh = $stale ? null : $snapshot;
        $issues = $fresh['issues'] ?? null;

        return view('central.system-monitoring', [
            'checkedAt' => $snapshot['checked_at'] ?? null,
            'schedulerStatus' => $stale ? 'degraded' : ($fresh === null ? 'unknown' : 'healthy'),
            'databaseStatus' => $fresh === null ? 'unknown' : ($fresh['database'] ? 'healthy' : 'down'),
            'queueNames' => SystemMonitoring::QUEUES,
            'queues' => $fresh['queues'] ?? [],
            'queueWaitWarning' => SystemMonitoring::QUEUE_WAIT_WARNING_SECONDS,
            'issues' => $issues === null ? null : array_slice($issues, 0, SystemMonitoring::ISSUE_LIMIT),
            'moreIssues' => count($issues ?? []) > SystemMonitoring::ISSUE_LIMIT,
            'requestMetrics' => $fresh['request_metrics'] ?? null,
        ]);
    }
}
