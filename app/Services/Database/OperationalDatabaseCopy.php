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
    public const TABLES = ['materials'];

    public function selectedTables(string $mode, array $selected): array
    {
        if (! in_array($mode, ['empty', 'default', 'include', 'exclude'], true)
            || array_diff($selected, self::TABLES) !== [] || ($mode === 'include' && $selected === [])) {
            throw ValidationException::withMessages(['copy_tables' => __('Select supported tables to copy or exclude.')]);
        }

        return match ($mode) {
            'include' => array_values(array_unique($selected)),
            'exclude' => array_values(array_diff(self::TABLES, $selected)),
            default => [],
        };
    }

    public function validateSource(User $actor, string $id, array $tables): TenantDatabase
    {
        $source = tenant()->operationalDatabases()->where('status', DatabaseStatus::ACTIVE)->find($id);
        if ($source === null || array_diff($tables, self::TABLES) !== []) {
            throw ValidationException::withMessages(['copy_source' => __('Select an active source database and supported tables.')]);
        }
        Gate::forUser($actor)->authorize('access', $source);

        return $source;
    }

    public function copy(TenantDatabase $source, TenantDatabase $destination, array $tables): array
    {
        if ($source->tenant_id !== $destination->tenant_id || $source->id === $destination->id
            || $source->type !== DatabaseType::OPERATIONAL || $destination->type !== DatabaseType::OPERATIONAL
            || $destination->fresh()->status !== DatabaseStatus::PROVISIONING
            || $source->fresh()->status !== DatabaseStatus::ACTIVE || $tables === [] || array_diff($tables, self::TABLES) !== []) {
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
            return $reader->transaction(function () use ($reader, $writer, $tables): array {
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
