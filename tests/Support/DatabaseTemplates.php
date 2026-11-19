<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use RuntimeException;
use Throwable;

/** Unseeded templates live only in this PHP process; every test gets its own database. */
final class DatabaseTemplates
{
    private static array $sql = [];

    private static array $files = [];

    public static function restore(string $connection, string $scope): void
    {
        self::guard($scope);
        $database = DB::connection($connection);
        if ($database->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Test templates require SQLite.');
        }
        $pdo = $database->getPdo();
        if ($pdo->query("SELECT count(*) FROM sqlite_master WHERE name NOT LIKE 'sqlite_%'")->fetchColumn() > 0) {
            throw new RuntimeException('A test template may only initialize an empty database.');
        }
        if (! isset(self::$sql[$scope])) {
            if (Artisan::call('migrate', [
                '--database' => $connection,
                '--path' => ['database/migrations/'.$scope],
                '--force' => true,
            ]) !== 0) {
                throw new RuntimeException(Artisan::output());
            }
            self::$sql[$scope] = self::snapshot($pdo);
        } else {
            self::load($pdo, self::$sql[$scope]);
        }
    }

    public static function copyTo(string $scope, string $path): void
    {
        self::guard($scope);
        clearstatcache(true, $path);
        if (! is_file($path) || filesize($path) !== 0) {
            throw new RuntimeException('A test template may only replace an empty fixture file.');
        }
        if (! isset(self::$files[$scope])) {
            // A private connection avoids disturbing the current tenant binding.
            $name = 'test_schema_template';
            config()->set('database.connections.'.$name, [
                'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
                'foreign_key_constraints' => true,
            ]);
            File::ensureDirectoryExists(storage_path('framework/testing'));
            $temporary = tempnam(storage_path('framework/testing'), 'schema-');
            if ($temporary === false) {
                throw new RuntimeException('Cannot create a test template file.');
            }
            try {
                self::restore($name, $scope);
                $pdo = DB::connection($name)->getPdo();
                // VACUUM INTO produces a standalone snapshot, including indexes and migration history.
                $pdo->exec('VACUUM INTO '.$pdo->quote($temporary));
                self::$files[$scope] = file_get_contents($temporary);
            } finally {
                DB::purge($name);
                config()->offsetUnset('database.connections.'.$name);
                unlink($temporary);
            }
        }
        if (file_put_contents($path, self::$files[$scope]) === false) {
            throw new RuntimeException('Cannot write a test database copy.');
        }
    }

    private static function guard(string $scope): void
    {
        if (! app()->environment('testing') || ! in_array($scope, ['central', 'primary', 'operational'], true)) {
            throw new RuntimeException('Database templates are restricted to test schemas.');
        }
    }

    private static function snapshot(PDO $pdo): string
    {
        $objects = $pdo->query("SELECT type, name, sql FROM sqlite_master WHERE sql IS NOT NULL AND name NOT LIKE 'sqlite_%' ORDER BY CASE type WHEN 'table' THEN 0 WHEN 'index' THEN 1 WHEN 'view' THEN 2 ELSE 3 END, name")->fetchAll(PDO::FETCH_ASSOC);
        $tables = array_filter($objects, fn (array $object) => $object['type'] === 'table');
        $sql = '';
        foreach ($tables as $table) {
            $sql .= $table['sql'].";\n";
            $name = '"'.str_replace('"', '""', $table['name']).'"';
            foreach ($pdo->query('SELECT * FROM '.$name)->fetchAll(PDO::FETCH_NUM) as $row) {
                $values = array_map(fn ($value) => $value === null ? 'NULL' : $pdo->quote((string) $value), $row);
                $sql .= 'INSERT INTO '.$name.' VALUES ('.implode(',', $values).");\n";
            }
        }
        foreach ($objects as $object) {
            if ($object['type'] !== 'table') {
                $sql .= $object['sql'].";\n";
            }
        }

        if ($pdo->query("SELECT count(*) FROM sqlite_master WHERE name = 'sqlite_sequence'")->fetchColumn() > 0) {
            $sql .= "DELETE FROM sqlite_sequence;\n";
            foreach ($pdo->query('SELECT name, seq FROM sqlite_sequence')->fetchAll(PDO::FETCH_ASSOC) as $sequence) {
                $sql .= 'INSERT INTO sqlite_sequence VALUES ('.$pdo->quote($sequence['name']).','.(int) $sequence['seq'].");\n";
            }
        }

        return $sql;
    }

    private static function load(PDO $pdo, string $sql): void
    {
        $foreignKeys = (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn();
        $pdo->exec('PRAGMA foreign_keys = OFF');
        try {
            $pdo->beginTransaction();
            $pdo->exec($sql);
            $pdo->commit();
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        } finally {
            $pdo->exec('PRAGMA foreign_keys = '.$foreignKeys);
        }
    }
}
