<?php

declare(strict_types=1);

namespace App\Actions\Databases;

use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Enums\TenantStatus;
use App\Models\Central\OperationalDatabaseMigration;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Services\Database\OperationalDatabaseTransfer;
use App\Services\Database\TenantConnectionFactory;
use App\Services\Database\TenantConnectionManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Platform CLI operation. Preference changes never invoke this action automatically. */
final class MigrateOperationalDatabaseToMysql
{
    private const CONNECTION_FIELDS = ['driver', 'host', 'port', 'database', 'username', 'password', 'connection_options', 'path', 'size_bytes'];

    public function __construct(
        private OperationalDatabaseTransfer $transfer,
        private TenantConnectionFactory $factory,
        private ProvisionTenantDatabase $provision,
        private TenantConnectionManager $connections,
    ) {}

    public function handle(Tenant $tenant, string $databaseId, bool $rollback = false, ?string $requestId = null): OperationalDatabaseMigration
    {
        if (! Str::isUlid($tenant->id) || ! Str::isUlid($databaseId)) {
            throw new RuntimeException('Valid tenant and database identifiers are required.');
        }
        // Local flock is also released on process termination, permitting explicit recovery.
        // Multi-host deployments must run these commands through a single migration worker.
        $directory = storage_path('app/private/database-migration-locks');
        File::ensureDirectoryExists($directory);
        $lock = fopen($directory.'/'.$tenant->id.'-'.$databaseId.'.lock', 'c');
        if ($lock === false || ! flock($lock, LOCK_EX | LOCK_NB)) {
            if (is_resource($lock)) {
                fclose($lock);
            }
            throw new RuntimeException('A migration command is already running for this database.');
        }
        try {
            if ($rollback) {
                $migration = OperationalDatabaseMigration::query()->where('tenant_id', $tenant->id)
                    ->where('tenant_database_id', $databaseId)->whereIn('status', ['running', 'recovery_required'])->latest('id')->firstOrFail();
                $this->recover($migration);

                return $migration->refresh();
            }

            $migration = $this->prepare($tenant, $databaseId, $requestId);
            $source = TenantDatabase::query()->findOrFail($databaseId);
            $sourceConnection = DB::build($this->factory->make($source));
            $targetConnection = null;
            try {
                $this->transfer->guard($sourceConnection, $migration->id, true);
                $migration->update(['phase' => 'source_locked']);
                $target = $this->provision->handle($tenant, DatabaseType::OPERATIONAL, seed: false,
                    name: 'migration-'.$migration->id, publish: false,
                    created: fn (TenantDatabase $target) => $migration->update(['target_database_id' => $target->id]));
                $targetConnection = DB::build($this->factory->make($target));
                $migration->update(['phase' => 'copying']);
                $verification = $this->transfer->copy($sourceConnection, $targetConnection);
                $this->connections->refreshSize($target);
                DB::connection('central')->transaction(function () use ($migration, $source, $target, $verification): void {
                    $tenant = Tenant::query()->lockForUpdate()->findOrFail($source->tenant_id);
                    $current = TenantDatabase::query()->lockForUpdate()->findOrFail($source->id);
                    if ($current->status !== DatabaseStatus::MIGRATING || $tenant->operational_database_driver !== DatabaseDriver::MYSQL
                        || in_array($tenant->status, [TenantStatus::DELETING, TenantStatus::DELETED], true)) {
                        throw new RuntimeException('Database state changed during migration.');
                    }
                    $current->update(array_merge($target->only(self::CONNECTION_FIELDS), [
                        'status' => $migration->source_snapshot['status'],
                    ]));
                    // Move ownership; never discard the resources now used by the original ID.
                    $target->delete();
                    $migration->update(['status' => 'completed', 'phase' => 'complete', 'verification' => $verification, 'finished_at' => now()]);
                });
                $this->connections->forget(DatabaseType::OPERATIONAL);

                return $migration->refresh();
            } catch (Throwable $exception) {
                // Cutover may already have committed even if post-commit connection cleanup failed.
                if ($migration->fresh()->status === 'completed') {
                    return $migration->refresh();
                }
                $targetConnection?->disconnect();
                $sourceConnection->disconnect();
                $failedPhase = $migration->phase;
                try {
                    $this->recover($migration);
                } catch (Throwable) {
                    $migration->update(['status' => 'recovery_required', 'error' => 'Automatic recovery incomplete; run explicit rollback.']);
                    throw new RuntimeException('Migration failed; the source remains paused. Run --rollback to recover.');
                }
                $detail = get_class($exception) === RuntimeException::class || $exception instanceof \App\Exceptions\TenantException
                    ? $exception->getMessage() : 'Provisioning or SQL compatibility error ('.class_basename($exception).').';
                $migration->update(['error' => mb_substr('Aborted during '.$failedPhase.': '.$detail, 0, 255)]);
                throw new RuntimeException('Migration failed verification or provisioning; SQLite was restored. See the migration phase in the central registry.');
            } finally {
                $sourceConnection->disconnect();
                $targetConnection?->disconnect();
            }
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function prepare(Tenant $tenant, string $databaseId, ?string $requestId): OperationalDatabaseMigration
    {
        return DB::connection('central')->transaction(function () use ($tenant, $databaseId, $requestId): OperationalDatabaseMigration {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            $database = $tenant->operationalDatabases()->lockForUpdate()->findOrFail($databaseId);
            if ($tenant->operational_database_driver !== DatabaseDriver::MYSQL
                || in_array($tenant->status, [TenantStatus::DELETING, TenantStatus::DELETED], true)
                || $database->driver !== DatabaseDriver::SQLITE
                || ! in_array($database->status, [DatabaseStatus::ACTIVE, DatabaseStatus::ARCHIVED], true)) {
                throw new RuntimeException('Migration requires a usable SQLite operational database and the tenant MySQL preference.');
            }
            $query = OperationalDatabaseMigration::query()->where('tenant_id', $tenant->id)->where('tenant_database_id', $databaseId);
            $request = $requestId === null ? null : (clone $query)->whereKey($requestId)->lockForUpdate()->firstOrFail();
            if (($request !== null && $request->status !== 'queued')
                || (clone $query)->when($requestId !== null, fn ($query) => $query->whereKeyNot($requestId))->whereIn('status', ['queued', 'running', 'recovery_required'])->exists()) {
                throw new RuntimeException('A migration is already pending for this database.');
            }
            $snapshot = $database->only(array_merge(self::CONNECTION_FIELDS, ['is_default']));
            $snapshot['driver'] = $database->driver->value;
            $snapshot['status'] = $database->status->value;
            $attributes = [
                'tenant_id' => $tenant->id, 'tenant_database_id' => $database->id,
                'status' => 'running', 'phase' => 'preparing', 'source_snapshot' => $snapshot,
            ];
            if ($request !== null) {
                $request->update($attributes);
                $migration = $request;
            } else {
                $migration = OperationalDatabaseMigration::query()->create($attributes);
            }
            $database->update(['status' => DatabaseStatus::MIGRATING]);

            return $migration;
        });
    }

    private function recover(OperationalDatabaseMigration $migration): void
    {
        $source = TenantDatabase::query()->where('tenant_id', $migration->tenant_id)->findOrFail($migration->tenant_database_id);
        if ($source->status !== DatabaseStatus::MIGRATING || $source->driver !== DatabaseDriver::SQLITE) {
            throw new RuntimeException('Recovery is allowed only before cutover.');
        }
        $target = TenantDatabase::query()->where('tenant_id', $migration->tenant_id)->find($migration->target_database_id);
        if ($target !== null) {
            $this->provision->discard($target);
            $target->delete();
        }
        $connection = DB::build($this->factory->make($source));
        try {
            $this->transfer->guard($connection, $migration->id, false);
        } finally {
            $connection->disconnect();
        }
        DB::connection('central')->transaction(function () use ($migration, $source): void {
            $source->update(['status' => $migration->source_snapshot['status']]);
            $migration->update(['status' => 'failed', 'phase' => 'rolled_back', 'error' => 'Aborted during '.$migration->phase.'; source restored.', 'finished_at' => now()]);
        });
    }
}
