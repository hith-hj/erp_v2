<?php

declare(strict_types=1);

namespace App\Services\Database;

use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Exceptions\TenantException;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use Illuminate\Config\Repository as Config;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Owns the lifecycle of the two dynamic tenancy connections
 * (`primary` and `operational`).
 *
 * This class replaces PrimaryDatabaseManager and OperationalDatabaseManager,
 * which each built the same sqlite/mysql configuration arrays independently
 * and each re-implemented the purge/reconnect dance. There is no per-type
 * behaviour left to justify a per-type class: primary and operational are
 * configured identically, they merely answer to different connection names.
 *
 * Plan-limit enforcement and schema migration deliberately do **not** live
 * here — see {@see DatabaseLimitGuard} and {@see DatabaseMigrator}.
 */
final class TenantConnectionManager
{
    public function __construct(
        private Config $config,
        private DatabaseManager $db,
        private TenantConnectionFactory $factory,
    ) {}

    /**
     * Bind the `primary` connection to a tenant's active primary database.
     *
     * Fails closed: a tenant without an active primary database is a
     * configuration error, never a reason to fall back to another connection.
     */
    public function initializeTenant(Tenant $tenant): void
    {
        $database = $tenant->primaryDatabase();

        if ($database === null || $database->status !== DatabaseStatus::ACTIVE) {
            throw new TenantException(
                'No active primary database found for tenant ['.$tenant->id.']'
            );
        }

        $this->configure($database);
    }

    /**
     * Bind the connection for a database record, requiring it to be active.
     *
     * This is the entry point for request-path initialisation: the middleware
     * must never open a connection to a provisioning or deleting database.
     */
    public function initialize(TenantDatabase $database): void
    {
        if ($database->status !== DatabaseStatus::ACTIVE) {
            throw new TenantException('Data-source ['.$database->id.'] is not active.');
        }

        $this->configure($database);
    }

    /**
     * Bind the connection for a database record regardless of its status.
     *
     * Required while provisioning: the record is still `provisioning` when its
     * own schema is being created. Callers on a request path must use
     * {@see initialize()} instead so this bypass cannot leak into production
     * request handling by accident.
     */
    public function configure(TenantDatabase $database): void
    {
        $connection = $this->factory->connectionFor($database->type);

        $this->config->set(
            'database.connections.'.$connection,
            $this->factory->make($database),
        );

        $this->db->purge($connection);
        $this->db->reconnect($connection);

        if ($database->driver === DatabaseDriver::SQLITE) {
            $this->applySqlitePragmas($connection);
        }
    }

    /**
     * Close and forget a dynamic connection.
     *
     * Must be called *before* deleting the underlying SQLite file: an open
     * handle (WAL sidecars included) blocks deletion on Windows.
     * `disconnect()` closes the PDO handle; `purge()` drops the resolved
     * instance so the next use reconnects cleanly.
     */
    public function forget(DatabaseType $type): void
    {
        $connection = $this->factory->connectionFor($type);

        try {
            DB::connection($connection)->disconnect();
        } catch (Throwable) {
            // The connection may never have been opened — forgetting an unopened
            // connection is a no-op.
        }

        $this->db->purge($connection);
    }

    /**
     * Remove a worker's tenant binding entirely, including its credentials.
     * An unbound connection must fail rather than reconnect to the last tenant.
     */
    public function reset(DatabaseType $type): void
    {
        $connection = $this->factory->connectionFor($type);

        $this->db->purge($connection);
        $this->config->set('database.connections.'.$connection, null);
    }

    /**
     * Recalculate and persist `size_bytes` for a database record.
     */
    public function refreshSize(TenantDatabase $database): void
    {
        $sizeBytes = $database->driver === DatabaseDriver::SQLITE
            ? $this->sqliteSizeBytes($database)
            : $this->mysqlSizeBytes($database);

        $database->update(['size_bytes' => $sizeBytes]);
    }

    /**
     * SQLite pragmas are best-effort: the connection stays usable even if they
     * silently fail (for example on a read-only replica).
     */
    private function applySqlitePragmas(string $connection): void
    {
        try {
            DB::connection($connection)->statement('PRAGMA foreign_keys = ON');
            DB::connection($connection)->statement('PRAGMA busy_timeout = 5000');
            DB::connection($connection)->statement('PRAGMA journal_mode = WAL');
        } catch (Throwable) {
            // Intentionally ignored.
        }
    }

    private function sqliteSizeBytes(TenantDatabase $database): int
    {
        if ($database->path === null || ! file_exists($database->path)) {
            return 0;
        }

        $size = 0;
        foreach ([$database->path, $database->path.'-wal'] as $path) {
            clearstatcache(true, $path);
            if (is_file($path)) {
                $size += (int) filesize($path);
            }
        }

        return $size;
    }

    private function mysqlSizeBytes(TenantDatabase $database): int
    {
        // Size belongs to the registry server, which may differ from the provisioning server.
        // An isolated connection also avoids replacing the user's selected operational connection.
        $connection = DB::build($this->factory->make($database));
        try {
            $result = $connection->selectOne('
                SELECT COALESCE(SUM(data_length + index_length), 0) AS size_bytes
                FROM information_schema.tables
                WHERE table_schema = :database
            ', ['database' => $database->database]);

            return (int) ($result?->size_bytes ?? 0);
        } finally {
            $connection->disconnect();
        }
    }
}
