<?php

declare(strict_types=1);

namespace App\Services\Database;

use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class OperationalDatabaseCopy
{
    public function __construct(private OperationalCopyCatalog $catalog) {}

    public function selectedTables(string $mode, array $selected): array
    {
        return $this->catalog->resolve($mode, $selected);
    }

    public function validateSource(User $actor, string $id, array $tables): TenantDatabase
    {
        Gate::forUser($actor)->authorize('databases.copy');
        $source = tenant()->operationalDatabases()->where('status', DatabaseStatus::ACTIVE)->find($id);
        if ($source === null || array_diff($tables, $this->catalog->tables()) !== []) {
            throw ValidationException::withMessages(['copy_source' => __('Select an active source database and supported tables.')]);
        }
        Gate::forUser($actor)->authorize('access', $source);

        return $source;
    }

    public function copy(TenantDatabase $source, TenantDatabase $destination, array $tables, ?User $actor = null): array
    {
        // Apply dependency closure even for callers bypassing the HTTP action.
        $tables = $this->catalog->resolve('include', $tables);
        if ($source->tenant_id !== $destination->tenant_id || $source->id === $destination->id
            || $source->type !== DatabaseType::OPERATIONAL || $destination->type !== DatabaseType::OPERATIONAL
            || $destination->fresh()->status !== DatabaseStatus::PROVISIONING
            || $source->fresh()->status !== DatabaseStatus::ACTIVE) {
            throw ValidationException::withMessages(['copy_source' => __('Select an active source database and supported tables.')]);
        }

        $factory = app(TenantConnectionFactory::class);
        config(['database.connections.copy_source' => $factory->make($source), 'database.connections.copy_destination' => $factory->make($destination)]);
        DB::purge('copy_source');
        DB::purge('copy_destination');

        try {
            $reader = DB::connection('copy_source');
            $writer = DB::connection('copy_destination');
            if ($source->driver === \App\Enums\DatabaseDriver::MYSQL) {
                $reader->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            }
            foreach ($tables as $table) {
                foreach ([$reader, $writer] as $connection) {
                    $schema = $connection->getSchemaBuilder();
                    if (! $schema->hasTable($table) || ! $schema->hasColumn($table, 'id')) {
                        throw ValidationException::withMessages(['copy_source' => __('Update the source database schema before copying.')]);
                    }
                    $localSchema = $connection->getDriverName() === 'sqlite' ? 'main' : $connection->getDatabaseName();
                    foreach ($schema->getForeignKeys($table) as $foreign) {
                        if (! in_array($foreign['foreign_table'], $this->catalog->dependencies($table), true)
                            || (isset($foreign['foreign_schema']) && $foreign['foreign_schema'] !== $localSchema)) {
                            throw ValidationException::withMessages(['copy_tables' => __('Copy rules do not cover the database relationships. Update the copy catalogue before copying.')]);
                        }
                    }
                }
                $expected = $writer->getSchemaBuilder()->getColumnListing($table);
                $actual = $reader->getSchemaBuilder()->getColumnListing($table);
                sort($expected);
                sort($actual);
                if ($expected !== $actual) {
                    throw ValidationException::withMessages(['copy_source' => __('Update the source database schema before copying.')]);
                }
            }

            // A read transaction supplies a consistent snapshot; query-builder inserts
            // preserve versions and soft deletes without firing per-record audit events.
            return $reader->transaction(function () use ($reader, $writer, $tables, $actor): array {
                foreach ($tables as $table) {
                    if ($reader->getSchemaBuilder()->hasColumn($table, 'deleted_at')
                        && $reader->table($table)->whereNotNull('deleted_at')->exists()) {
                        Gate::forUser(($actor ?? auth('tenant')->user())?->fresh())->authorize('access-archived-data');
                    }
                }

                return $writer->transaction(function () use ($reader, $writer, $tables): array {
                    $counts = [];
                    foreach ($tables as $table) {
                        $counts[$table] = 0;
                        $reader->table($table)->orderBy('id')->chunkById(100, function ($rows) use ($writer, $table, &$counts): void {
                            $writer->table($table)->insert($rows->map(fn ($row) => (array) $row)->all());
                            $counts[$table] += $rows->count();
                        });
                    }

                    return $counts;
                });
            });
        } finally {
            DB::purge('copy_source');
            DB::purge('copy_destination');
            config(['database.connections.copy_source' => null, 'database.connections.copy_destination' => null]);
        }
    }
}
