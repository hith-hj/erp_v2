<?php

declare(strict_types=1);

namespace App\Services\Monitoring;

use App\Enums\TenantStatus;
use App\Models\Central\OperationalDatabaseMigration;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use Carbon\CarbonImmutable;
use Closure;
use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use RuntimeException;

final class SystemMonitoring
{
    public const QUEUES = ['inbox-delivery', 'operational-migrations'];

    public const STALE_AFTER_SECONDS = 180;

    public const QUEUE_WAIT_WARNING_SECONDS = 300;

    public const ISSUE_LIMIT = 25;

    private const CACHE_KEY = 'system-monitoring:v1';

    public function __construct(private RequestMetrics $requestMetrics) {}

    public function snapshot(): ?array
    {
        return $this->check(fn () => Cache::get(self::CACHE_KEY));
    }

    public function collect(): void
    {
        $time = CarbonImmutable::now();
        $database = $this->check(fn () => DB::connection('central')->selectOne('select 1')) !== null;
        $failures = $this->check(fn () => $this->queueFailures($time));
        $queues = [];

        foreach (self::QUEUES as $name) {
            $queues[$name] = $this->check(function () use ($name, $time, $failures): array {
                $queue = Queue::connection($name);
                $pending = $queue->pendingSize();
                $oldest = $queue->creationTimeOfOldestPendingJob();

                return [
                    'pending' => $pending,
                    'wait' => $oldest === null ? null : max(0, $time->timestamp - $oldest),
                    'failures' => $failures === null ? null : (int) ($failures[$name] ?? 0),
                ];
            });
        }

        $issues = $database ? $this->check(fn () => $this->tenantIssues($time)) : null;
        $requestSummary = config('monitoring.request_metrics') ? $this->check(fn () => $this->requestMetrics->summarize($time->timestamp)) : null;

        if (! Cache::forever(self::CACHE_KEY, [
            'checked_at' => $time->timestamp,
            'database' => $database,
            'queues' => $queues,
            'issues' => $issues,
            'request_metrics' => $requestSummary,
        ])) {
            throw new RuntimeException('Could not store the Central System Monitoring snapshot.');
        }
    }

    private function queueFailures(CarbonImmutable $time): ?array
    {
        if (! in_array(config('queue.failed.driver'), ['database', 'database-uuids'], true)) {
            return null;
        }

        return DB::connection(config('queue.failed.database'))
            ->table(config('queue.failed.table'))
            ->whereIn('connection', self::QUEUES)
            ->where('failed_at', '>=', $time->subDay())
            ->selectRaw('connection, count(*) as total')
            ->groupBy('connection')
            ->pluck('total', 'connection')
            ->all();
    }

    private function tenantIssues(CarbonImmutable $time): array
    {
        $failures = Tenant::query()->where('status', TenantStatus::FAILED)
            ->latest('updated_at')->limit(self::ISSUE_LIMIT + 1)->get(['id', 'name', 'updated_at']);
        $stalled = Tenant::query()->where('status', TenantStatus::PROVISIONING)
            ->where('created_at', '<=', $time->subMinutes(15))
            ->latest('created_at')->limit(self::ISSUE_LIMIT + 1)->get(['id', 'name', 'created_at']);

        $migrationIssues = ['failed', 'recovery_required'];
        $databases = TenantDatabase::query()
            ->whereHas('tenant', fn ($query) => $query->whereNotIn('status', [TenantStatus::DELETING, TenantStatus::DELETED]))
            ->with('tenant:id,name')
            ->join('operational_database_migrations as migration', 'migration.tenant_database_id', '=', 'tenant_databases.id')
            ->where('migration.id', OperationalDatabaseMigration::query()
                ->whereColumn('tenant_database_id', 'tenant_databases.id')->select('id')->latest('id')->limit(1))
            ->whereIn('migration.status', $migrationIssues)
            ->orderByRaw('case when migration.status = ? then 0 else 1 end', ['recovery_required'])
            ->orderByRaw('coalesce(migration.finished_at, migration.updated_at) desc')
            ->limit(self::ISSUE_LIMIT + 1)
            ->get(['tenant_databases.id', 'tenant_databases.tenant_id', 'tenant_databases.name', 'migration.status as migration_status',
                DB::raw('coalesce(migration.finished_at, migration.updated_at) as migration_issue_at')]);

        $issues = collect();

        foreach ($databases as $database) {
            $issues->push([
                'tenant_id' => $database->tenant_id,
                'tenant' => $database->tenant->name,
                'database' => $database->name,
                'type' => $database->migration_status === 'recovery_required' ? 'migration_recovery' : 'migration_failed',
                'since' => CarbonImmutable::parse($database->migration_issue_at)->timestamp,
            ]);
        }

        foreach ($failures as $tenant) {
            $issues->push(['tenant_id' => $tenant->id, 'tenant' => $tenant->name, 'database' => null,
                'type' => 'provisioning_failed', 'since' => $tenant->updated_at->timestamp]);
        }

        foreach ($stalled as $tenant) {
            $issues->push(['tenant_id' => $tenant->id, 'tenant' => $tenant->name, 'database' => null,
                'type' => 'provisioning_stalled', 'since' => $tenant->created_at->timestamp]);
        }

        return $issues->sortBy([
            fn (array $a, array $b) => $this->severity($a['type']) <=> $this->severity($b['type']),
            ['since', 'desc'],
        ])->take(self::ISSUE_LIMIT + 1)->values()->all();
    }

    private function severity(string $issue): int
    {
        return match ($issue) {
            'migration_recovery' => 0,
            'migration_failed', 'provisioning_failed' => 1,
            'provisioning_stalled' => 2,
        };
    }

    private function check(Closure $probe): mixed
    {
        try {
            return $probe();
        } catch (Exception $exception) {
            report($exception);

            return null;
        }
    }
}
