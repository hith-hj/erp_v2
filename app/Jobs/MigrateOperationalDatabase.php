<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Databases\MigrateOperationalDatabaseToMysql;
use App\Enums\DatabaseStatus;
use App\Models\Central\OperationalDatabaseMigration;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use Illuminate\Contracts\Queue\ShouldQueue;
use Throwable;

final class MigrateOperationalDatabase implements ShouldQueue
{
    public int $tries = 1;

    public int $timeout = 3600;

    public bool $failOnTimeout = true;

    public function __construct(public string $migrationId) {}

    public function handle(MigrateOperationalDatabaseToMysql $migrate): void
    {
        $migration = OperationalDatabaseMigration::query()->findOrFail($this->migrationId);
        // A completed/started job must never be replayed automatically after interruption.
        if ($migration->status !== 'queued') {
            return;
        }
        try {
            $migrate->handle(Tenant::query()->findOrFail($migration->tenant_id), $migration->tenant_database_id, requestId: $migration->id);
        } catch (Throwable) {
            $this->recordFailure();
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->recordFailure();
    }

    private function recordFailure(): void
    {
        $migration = OperationalDatabaseMigration::query()->find($this->migrationId);
        if ($migration === null || in_array($migration->status, ['completed', 'failed', 'recovery_required'], true)) {
            return;
        }
        $paused = TenantDatabase::query()->whereKey($migration->tenant_database_id)->where('status', DatabaseStatus::MIGRATING)->exists();
        $migration->update([
            'status' => $paused ? 'recovery_required' : 'failed',
            'error' => $paused ? 'Migration interrupted; explicit recovery is required.' : 'Migration could not start. Check the tenant and database settings.',
            'finished_at' => now(),
        ]);
    }
}
