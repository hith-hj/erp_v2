<?php

declare(strict_types=1);

namespace App\Services\Database;

use App\Enums\DatabaseDriver;
use App\Exceptions\TenantException;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use Illuminate\Config\Repository as Config;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\DB;

final class PrimaryDatabaseManager
{
    public function __construct(
        private Config $config,
        private DatabaseManager $db,
    ) {}

    /**
     * Configure the "primary" connection for the given tenant.
     *
     * Throws TenantException if no active primary database is found.
     */
    public function initialize(Tenant $tenant): void
    {
        $db = $tenant->primaryDatabase();

        if ($db === null || $db->status->value !== 'active') {
            throw new TenantException(
                'No active primary database found for tenant ['.$tenant->id.']'
            );
        }

        $this->configureConnection($db);
    }

    /**
     * Configure the "primary" connection from a TenantDatabase record.
     */
    public function configureFrom(TenantDatabase $db): void
    {
        $this->configureConnection($db);
    }

    private function configureConnection(TenantDatabase $db): void
    {
        $config = match ($db->driver) {
            DatabaseDriver::MYSQL => $this->mysqlConfig($db),
            DatabaseDriver::SQLITE => $this->sqliteConfig($db),
        };

        $this->config->set('database.connections.primary', $config);

        DB::purge('primary');
        DB::reconnect('primary');
    }

    /**
     * MySQL configuration for a tenant primary database.
     *
     * Every credential comes from the central registry — never from .env.
     *
     * @return array<string, mixed>
     */
    private function mysqlConfig(TenantDatabase $db): array
    {
        return [
            'driver' => 'mysql',
            'host' => $db->host,
            'port' => (string) $db->port,
            'database' => $db->database,
            'username' => $db->username,
            'password' => $db->getRawPassword(),
            'charset' => 'utf8mb4',
            'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '',
            'prefix_indexes' => true,
            'strict' => true,
            'engine' => null,
            // MySQL option for Laravel 12 (PHP 8.2 compat)
            'options' => [],
        ];
    }

    /**
     * SQLite configuration for a tenant primary database.
     *
     * The production primary database is MySQL, but supporting SQLite keeps
     * local installations and the automated test-suite runnable without a
     * MySQL server. The file path is used verbatim (it is always generated
     * from ULIDs — never from request input).
     *
     * @return array<string, mixed>
     */
    private function sqliteConfig(TenantDatabase $db): array
    {
        $database = $db->path ?? $db->database;

        if ($database === null || $database === '') {
            throw new TenantException(
                'SQLite primary database ['.$db->id.'] has no usable path.'
            );
        }

        return [
            'driver' => 'sqlite',
            'database' => $database,
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => 5000,
            'journal_mode' => 'WAL',
            'synchronous' => 'NORMAL',
            'transaction_mode' => 'DEFERRED',
        ];
    }
}
