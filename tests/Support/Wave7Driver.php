<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Database\DatabaseMigrator;
use App\Services\Database\TenantConnectionManager;
use Illuminate\Support\Str;
use PDO;
use RuntimeException;
use Throwable;

final class Wave7Driver
{
    private static ?PDO $pdo = null;

    private static ?string $schema = null;

    public static function configure(object $test): void
    {
        $port = getenv('WAVE7_MYSQL_PORT');
        if (($port !== false && $port !== '') || (int) getenv('WAVE7_VOLUME') > 0) {
            // InnoDB's empty schema and volume fixtures exceed the small default SQLite test plan.
            $test->tenant->currentPlan()->update(['limits_json' => [
                'max_operational_databases' => 2, 'max_database_size_mb' => 1024,
                'max_total_database_size_mb' => 2048,
            ]]);
        }
        if ($port === false || $port === '') {
            return;
        }
        if (! ctype_digit($port)) {
            throw new RuntimeException('WAVE7_MYSQL_PORT must be a local test server port.');
        }
        // Explicitly enabled loopback disposable server only; never application credentials or existing schemas.
        $first = self::$pdo === null;
        if ($first) {
            self::$pdo = new PDO('mysql:host=127.0.0.1;port='.$port, 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
            self::$schema = 'wave7_'.mb_strtolower((string) Str::ulid());
            self::$pdo->exec('CREATE DATABASE `'.self::$schema.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            register_shutdown_function(function (): void {
                if (preg_match('/^wave7_[a-z0-9]{26}$/D', self::$schema ?? '') === 1) {
                    self::$pdo?->exec('DROP DATABASE `'.self::$schema.'`');
                }
            });
        } else {
            self::$pdo->exec('SET FOREIGN_KEY_CHECKS=0');
            self::$pdo->beginTransaction();
            try {
                $tables = self::$pdo->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = '.self::$pdo->quote(self::$schema))->fetchAll(PDO::FETCH_COLUMN);
                foreach ($tables as $table) {
                    if ($table !== 'migrations' && preg_match('/^[a-z0-9_]+$/D', $table) === 1) {
                        self::$pdo->exec('DELETE FROM `'.self::$schema.'`.`'.$table.'`');
                    }
                }
                self::$pdo->commit();
            } catch (Throwable $exception) {
                self::$pdo->rollBack();
                throw $exception;
            } finally {
                self::$pdo->exec('SET FOREIGN_KEY_CHECKS=1');
            }
        }
        $test->database->update(['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => $port,
            'database' => self::$schema, 'username' => 'root', 'password' => '', 'path' => null]);
        if ($first) {
            app(DatabaseMigrator::class)->migrate($test->database->fresh());
        }
    }

    public static function cleanup(object $test): void
    {
        if (self::$pdo !== null) {
            app(TenantConnectionManager::class)->forget(\App\Enums\DatabaseType::OPERATIONAL);
        }
    }
}
