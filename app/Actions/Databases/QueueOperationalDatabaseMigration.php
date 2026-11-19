<?php

declare(strict_types=1);

namespace App\Actions\Databases;

use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Enums\TenantStatus;
use App\Jobs\MigrateOperationalDatabase;
use App\Models\Central\OperationalDatabaseMigration;
use App\Models\Central\Tenant;
use App\Models\Central\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

final class QueueOperationalDatabaseMigration
{
    public function handle(User $actor, Tenant $tenant, string $databaseId): OperationalDatabaseMigration
    {
        abort_unless($actor->exists && User::query()->whereKey($actor->id)->exists(), 403);

        return DB::connection('central')->transaction(function () use ($tenant, $databaseId): OperationalDatabaseMigration {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $database = $tenant->operationalDatabases()->lockForUpdate()->findOrFail($databaseId);
            $pending = OperationalDatabaseMigration::query()->where('tenant_id', $tenant->id)
                ->where('tenant_database_id', $databaseId)->whereIn('status', ['queued', 'running', 'recovery_required'])->first();
            abort_if($pending !== null, 409, __('tenant-driver.migration_pending'));
            abort_unless($tenant->operational_database_driver === DatabaseDriver::MYSQL
                && ! in_array($tenant->status, [TenantStatus::DELETED, TenantStatus::DELETING], true)
                && $database->driver === DatabaseDriver::SQLITE
                && in_array($database->status, [DatabaseStatus::ACTIVE, DatabaseStatus::ARCHIVED], true), 409, __('tenant-driver.migration_unavailable'));

            $migration = OperationalDatabaseMigration::query()->create([
                'tenant_id' => $tenant->id, 'tenant_database_id' => $databaseId,
                'status' => 'queued', 'phase' => 'queued', 'source_snapshot' => [],
            ]);
            // Queue row and request share the same central transaction: publish both or neither.
            Queue::connection('operational-migrations')->push(new MigrateOperationalDatabase($migration->id));

            return $migration;
        });
    }
}
