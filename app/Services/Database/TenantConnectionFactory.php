<?php

declare(strict_types=1);

namespace App\Services\Database;

use App\Enums\DatabaseDriver;
use App\Enums\DatabaseType;
use App\Exceptions\TenantException;
use App\Models\Central\TenantDatabase;

/**
 * The single source of truth for "what does a TenantDatabase record mean at
 * runtime?".
 *
 * Two questions used to be answered independently — and inconsistently — by
 * PrimaryDatabaseManager, OperationalDatabaseManager and MigrateTenantDatabase:
 *
 *  1. Which Laravel connection name backs this database type?  (`primary` /
 *     `operational`)
 *  2. Which connection configuration array does this record describe?
 *
 * and a third, by every provisioning action: which migration path and which
 * seeders belong to this type. All four mappings now live here, so adding a
 * database type is a one-file change instead of a sweep.
 */
final class TenantConnectionFactory
{
    /**
     * The dynamic Laravel connection name backing a database type.
     */
    public function connectionFor(DatabaseType $type): string
    {
        return match ($type) {
            DatabaseType::PRIMARY => 'primary',
            DatabaseType::OPERATIONAL => 'operational',
        };
    }

    /**
     * The migration directory holding the schema for a database type.
     */
    public function migrationPathFor(DatabaseType $type): string
    {
        return match ($type) {
            DatabaseType::PRIMARY => (string) config('tenancy.migration_paths.primary'),
            DatabaseType::OPERATIONAL => (string) config('tenancy.migration_paths.operational'),
        };
    }

    /**
     * The seeders a freshly migrated database of this type needs.
     *
     * @return array<int, class-string<\Database\Seeders\Seeder>>
     */
    public function seedersFor(DatabaseType $type): array
    {
        return match ($type) {
            DatabaseType::PRIMARY => [
                \Database\Seeders\Primary\RbacSeeder::class,
                \Database\Seeders\Primary\TenantSettingsSeeder::class,
            ],
            DatabaseType::OPERATIONAL => [
                \Database\Seeders\Operational\ReferenceDataSeeder::class,
                \Database\Seeders\Operational\MaterialSeeder::class,
            ],
        };
    }

    /**
     * Build the connection configuration array described by a registry row.
     *
     * Every credential comes from the central registry — never from .env.
     *
     * @return array<string, mixed>
     */
    public function make(TenantDatabase $database): array
    {
        return match ($database->driver) {
            DatabaseDriver::SQLITE => $this->sqliteConfig($database),
            DatabaseDriver::MYSQL => $this->mysqlConfig($database),
        };
    }

    /**
     * MySQL configuration for a tenant database.
     *
     * @return array<string, mixed>
     */
    private function mysqlConfig(TenantDatabase $database): array
    {
        return [
            'driver' => 'mysql',
            'host' => $database->host,
            'port' => (string) $database->port,
            'database' => $database->database,
            'username' => $database->username,
            'password' => $database->password,
            'unix_socket' => $database->connection_options['unix_socket'] ?? '',
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            'options' => $database->connection_options['options'] ?? [],
        ];
    }

    /**
     * SQLite configuration for a tenant database.
     *
     * The production primary database is MySQL, but supporting SQLite keeps
     * local installations and the automated test-suite runnable without a
     * MySQL server. The file path is used verbatim (it is always generated
     * from ULIDs — never from request input).
     *
     * @return array<string, mixed>
     */
    private function sqliteConfig(TenantDatabase $database): array
    {
        $path = $database->path ?? $database->database;

        if ($path === null || $path === '') {
            throw new TenantException(
                'SQLite database ['.$database->id.'] has no usable path.'
            );
        }

        return [
            'driver' => 'sqlite',
            'database' => $path,
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => 5000,
            'journal_mode' => 'WAL',
            'synchronous' => 'NORMAL',
            'transaction_mode' => 'DEFERRED',
        ];
    }
}
