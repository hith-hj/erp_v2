<?php

declare(strict_types=1);

namespace App\Services\Database;

use App\Enums\DatabaseDriver;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\ActivityLog;
use App\Models\Primary\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RuntimeException;
use Throwable;

final class OperationalDatabaseDetails
{
    public function summary(User $actor, TenantDatabase $database): array
    {
        Gate::forUser($actor)->authorize('view', $database);
        app(TenantConnectionManager::class)->refreshSize($database);
        if (! Gate::forUser($actor)->allows('access-archived-data')) {
            return ['tables' => null];
        }

        $connection = DB::build(app(TenantConnectionFactory::class)->make($database));
        try {
            if ($database->driver === DatabaseDriver::MYSQL) {
                $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            }

            return $connection->transaction(function () use ($connection): array {
                $tables = [];
                foreach ($connection->getSchemaBuilder()->getTables() as $table) {
                    $tables[$table['name']] = $connection->table($table['name'])->count();
                }
                ksort($tables);

                return ['tables' => $tables];
            });
        } finally {
            $connection->disconnect();
        }
    }

    /** A self-contained SQLite snapshot, including committed WAL content. */
    public function snapshot(User $actor, TenantDatabase $database): string
    {
        Gate::forUser($actor)->authorize('view', $database);
        Gate::forUser($actor)->authorize('databases.download');
        abort_unless($database->driver === DatabaseDriver::SQLITE, 409, __('database-details.sqlite_only'));
        $directory = storage_path('app/private/database-exports');
        app('files')->ensureDirectoryExists($directory);
        $path = tempnam($directory, 'snapshot-');
        if ($path === false) {
            throw new RuntimeException('Could not create the database snapshot file.');
        }
        $connection = null;
        try {
            $connection = DB::build(app(TenantConnectionFactory::class)->make($database));
            // Use a separate connection outside any transaction. Copying the
            // source file directly could omit committed writes in its WAL.
            $connection->statement('PRAGMA busy_timeout = 5000');
            $connection->statement('VACUUM main INTO ?', [$path]);
            $entry = new ActivityLog;
            $entry->fill([
                'action_type' => 'database_snapshot_created', 'actionable_type' => TenantDatabase::class,
                'actionable_id' => $database->id, 'operational_database_ulid' => $database->id,
                'actor_id' => $actor->id, 'new_values' => ['format' => 'sqlite'],
            ]);
            $entry->created_at = now();
            $entry->save();

            return $path;
        } catch (Throwable $exception) {
            unlink($path);
            throw $exception;
        } finally {
            $connection?->disconnect();
        }
    }
}
