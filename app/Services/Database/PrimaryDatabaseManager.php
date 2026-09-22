<?php

declare(strict_types=1);

namespace App\Services\Database;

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
        $config = [
            'driver' => $db->driver->value,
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
            // MySQL option for Laravel 12 (PHP 8.2 compat)
            'options' => [],
        ];

        $this->config->set('database.connections.primary', $config);

        DB::purge('primary');
        DB::reconnect('primary');
    }
}
