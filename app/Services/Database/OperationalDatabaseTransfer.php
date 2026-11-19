<?php

declare(strict_types=1);

namespace App\Services\Database;

use Illuminate\Database\Connection;
use RuntimeException;
use Throwable;

/** Offline, loss-detecting data transfer between schemas already created by migrations. */
final class OperationalDatabaseTransfer
{
    public function guard(Connection $source, string $migrationId, bool $enable): void
    {
        $prefix = 'erp_migration_'.mb_strtolower($migrationId).'_';
        $source->statement('PRAGMA busy_timeout = 10000');
        $source->statement('BEGIN IMMEDIATE');
        try {
            if ($enable) {
                if ($source->table('sqlite_master')->where('type', 'trigger')->exists()) {
                    throw new RuntimeException('Source triggers require explicit migration review.');
                }
                foreach ($source->getSchemaBuilder()->getTables() as $table) {
                    foreach (['INSERT', 'UPDATE', 'DELETE'] as $operation) {
                        $name = $prefix.mb_substr(hash('sha256', $table['name'].$operation), 0, 16);
                        $source->statement('CREATE TRIGGER "'.$name.'" BEFORE '.$operation.' ON '.$source->getQueryGrammar()->wrapTable($table['name'])." BEGIN SELECT RAISE(ABORT, 'Database is paused for migration'); END");
                    }
                }
            } else {
                foreach ($source->table('sqlite_master')->where('type', 'trigger')->pluck('name') as $name) {
                    if (str_starts_with($name, $prefix) && preg_match('/^[a-z0-9_]+$/', $name)) {
                        $source->statement('DROP TRIGGER "'.$name.'"');
                    }
                }
            }
            $source->statement('COMMIT');
        } catch (Throwable $exception) {
            $source->statement('ROLLBACK');
            throw $exception;
        }
    }

    public function copy(Connection $source, Connection $target): array
    {
        $tables = array_column($source->getSchemaBuilder()->getTables(), 'name');
        $targetTables = array_column($target->getSchemaBuilder()->getTables(), 'name');
        sort($tables);
        sort($targetTables);
        if ($tables !== $targetTables) {
            throw new RuntimeException('Source and destination tables differ. Update the source schema first.');
        }
        foreach ($tables as $table) {
            $columns = $source->getSchemaBuilder()->getColumnListing($table);
            $other = $target->getSchemaBuilder()->getColumnListing($table);
            sort($columns);
            sort($other);
            if ($columns !== $other || ! in_array('id', $columns, true)) {
                throw new RuntimeException('Unsupported or mismatched columns in '.$table.'.');
            }
        }
        $target->statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            return $target->transaction(function () use ($source, $target, $tables): array {
                foreach ($tables as $table) {
                    $target->table($table)->delete();
                    $source->table($table)->orderBy('id')->chunkById(200, function ($rows) use ($target, $table): void {
                        $target->table($table)->insert($rows->map(fn ($row) => (array) $row)->all());
                    });
                }
                $verification = [];
                foreach ($tables as $table) {
                    $types = collect($target->getSchemaBuilder()->getColumns($table))->pluck('type_name', 'name')->all();
                    $expected = $this->fingerprint($source, $table, $types);
                    $actual = $this->fingerprint($target, $table, $types);
                    if ($expected !== $actual) {
                        throw new RuntimeException('Data verification failed for '.$table.'.');
                    }
                    $verification[$table] = $actual;
                    foreach ($target->getSchemaBuilder()->getForeignKeys($table) as $foreign) {
                        if (($foreign['foreign_schema'] ?? $target->getDatabaseName()) !== $target->getDatabaseName()) {
                            throw new RuntimeException('Cross-database foreign keys are not supported.');
                        }
                        $query = $target->table($table.' as child')->leftJoin($foreign['foreign_table'].' as parent', function ($join) use ($foreign): void {
                            foreach ($foreign['columns'] as $index => $column) {
                                $join->on('child.'.$column, '=', 'parent.'.$foreign['foreign_columns'][$index]);
                            }
                        });
                        foreach ($foreign['columns'] as $column) {
                            $query->whereNotNull('child.'.$column);
                        }
                        if ($query->whereNull('parent.'.$foreign['foreign_columns'][0])->exists()) {
                            throw new RuntimeException('Foreign key verification failed for '.$table.'.');
                        }
                    }
                }

                return $verification;
            });
        } finally {
            $target->statement('SET FOREIGN_KEY_CHECKS=1');
        }
    }

    private function fingerprint(Connection $connection, string $table, array $types): array
    {
        $hash = hash_init('sha256');
        $count = 0;
        $connection->table($table)->orderBy('id')->chunkById(200, function ($rows) use ($types, $hash, &$count): void {
            foreach ($rows as $row) {
                $values = (array) $row;
                ksort($values);
                foreach ($values as $column => &$value) {
                    if ($value === null) {
                        continue;
                    }
                    if (($types[$column] ?? '') === 'json') {
                        $value = $this->canonicalJson(json_decode((string) $value, true, flags: JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING));
                    } else {
                        $value = (string) $value;
                    }
                }
                unset($value);
                hash_update($hash, json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n");
                $count++;
            }
        });

        return ['rows' => $count, 'sha256' => hash_final($hash)];
    }

    private function canonicalJson(mixed $value): mixed
    {
        if (is_array($value)) {
            if (! array_is_list($value)) {
                ksort($value);
            }
            foreach ($value as &$item) {
                $item = $this->canonicalJson($item);
            }
        }

        return $value;
    }
}
