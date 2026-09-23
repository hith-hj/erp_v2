<?php

declare(strict_types=1);

namespace App\Services\Database;

use App\Enums\DatabaseDriver;
use App\Enums\DatabaseType;
use App\Exceptions\PlanLimitExceededException;
use App\Exceptions\TenantException;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use Illuminate\Config\Repository as Config;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\DB;
use Throwable;

final class OperationalDatabaseManager
{
    public function __construct(
        private Config $config,
        private DatabaseManager $db,
    ) {}

    /**
     * Configure the "operational" connection for the given data-source.
     *
     * Supports sqlite and mysql drivers.
     */
    public function initialize(TenantDatabase $db): void
    {
        if ($db->type !== DatabaseType::OPERATIONAL) {
            throw new TenantException('Expected an operational database, got ['.$db->type->value.'].');
        }

        if ($db->status->value !== 'active') {
            throw new TenantException('Data-source ['.$db->id.'] is not active.');
        }

        $config = $this->buildConfig($db);
        $this->config->set('database.connections.operational', $config);

        DB::purge('operational');
        DB::reconnect('operational');

        $this->applySqlitePragmas($db);
    }
    /************************************************************************
     * Plan-limit enforcement (Step 4.3)
     ***********************************************************************/

    /**
     * Verify the tenant's plan can accommodate the projected operational
     * database footprint. Throws PlanLimitExceededException on any breach.
     */
    public function checkPlanLimits(Tenant $tenant, ?float $projectedSizeMb = null): void
    {
        // `plan` is a real column (the current plan's ULID) whose value
        // shadows the same-named belongsTo relation on attribute reads, so
        // resolve the related Plan explicitly through the relation builder.
        $plan = $this->resolvePlan($tenant);

        // Count check
        $activeCount = $tenant->activeOperationalDatabases()->count();
        if ($plan->max_operational_databases !== null
            && $activeCount >= $plan->max_operational_databases) {
            throw new PlanLimitExceededException(
                'Plan limit reached: maximum '.$plan->max_operational_databases
                .' operational databases allowed.'
            );
        }

        // Size check
        $totalMb = $this->totalSizeMb($tenant);

        if ($projectedSizeMb !== null) {
            $totalMb += $projectedSizeMb;
        }

        if ($plan->max_total_database_size_mb !== null
            && $totalMb > $plan->max_total_database_size_mb) {
            throw new PlanLimitExceededException(
                'Plan limit reached: total operational database size ('
                .(round($totalMb, 2)).' MB) exceeds the maximum of '
                .$plan->max_total_database_size_mb.' MB.'
            );
        }
    }

    /**
     * Runtime plan-limit enforcement for *existing* operational databases
     * (Spec §35 "Runtime enforcement", Step 7.5).
     *
     * Only the total size cap is re-checked. Re-applying the creation-time
     * count cap here would reject a tenant that is already legitimately using
     * a provisioned database once its count equals the plan cap.
     */
    public function assertUsageWithinPlanLimits(Tenant $tenant): void
    {
        $plan = $this->resolvePlan($tenant);

        if ($plan->max_total_database_size_mb === null) {
            return;
        }

        $totalMb = $this->totalSizeMb($tenant);

        if ($totalMb > $plan->max_total_database_size_mb) {
            throw new PlanLimitExceededException(
                'Plan limit exceeded: total operational database size ('
                .(round($totalMb, 2)).' MB) exceeds the maximum of '
                .$plan->max_total_database_size_mb.' MB.'
            );
        }
    }

    /************************************************************************
     * Size refresh (Step 4.4)
     ***********************************************************************/

    /**
     * Recalculate and persist size_bytes for the given operational database.
     */
    public function refreshSize(TenantDatabase $db): void
    {
        if ($db->driver === DatabaseDriver::SQLITE) {
            $sizeBytes = $this->sqliteSizeBytes($db);
        } else {
            $sizeBytes = $this->mysqlSizeBytes($db);
        }

        $db->update(['size_bytes' => $sizeBytes]);
    }

    /************************************************************************
     * Configuration without status check (provisioning / testing only).
     ***********************************************************************/

    /**
     * Configure the "operational" connection from a TenantDatabase record
     * without requiring the database to be active.
     *
     * Used during provisioning (when the database is still in PROVISIONING
     * status) and in tests. The {@see initialize} method remains the correct
     * way to configure an operational connection for a live request.
     */
    public function configureFrom(TenantDatabase $db): void
    {
        $config = $this->buildConfig($db);

        $this->config->set('database.connections.operational', $config);

        DB::purge('operational');
        DB::reconnect('operational');

        $this->applySqlitePragmas($db);
    }

    /**
     * Resolve the tenant's current plan, failing closed when none is assigned.
     */
    private function resolvePlan(Tenant $tenant): Plan
    {
        $plan = $tenant->plan()->first();

        if ($plan === null) {
            throw new TenantException(
                'No plan assigned to tenant ['.$tenant->id.']'
            );
        }

        return $plan;
    }

    /**
     * Combined size (in MB) of the tenant's active operational databases.
     */
    private function totalSizeMb(Tenant $tenant): float
    {
        return $tenant->activeOperationalDatabases()->sum('size_bytes') / 1_048_576;
    }

    private function sqliteSizeBytes(TenantDatabase $db): int
    {
        if ($db->path === null || ! file_exists($db->path)) {
            return 0;
        }

        return (int) filesize($db->path);
    }

    private function mysqlSizeBytes(TenantDatabase $db): int
    {
        $result = DB::connection('operational')
            ->selectOne('
                SELECT ROUND(
                    SUM(data_length + index_length) / 1024 / 1024, 2
                ) AS size_mb
                FROM information_schema.tables
                WHERE table_schema = :database
            ', ['database' => $db->database]);

        return (int) (($result?->size_mb ?? 0) * 1_048_576);
    }

    /************************************************************************
     * Internals
     ***********************************************************************/

    private function buildConfig(TenantDatabase $db): array
    {
        return match ($db->driver) {
            DatabaseDriver::SQLITE => $this->sqliteConfig($db),
            DatabaseDriver::MYSQL => $this->mysqlConfig($db),
        };
    }

    private function sqliteConfig(TenantDatabase $db): array
    {
        return [
            'driver' => 'sqlite',
            'database' => $db->path,
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => 5000,
            'journal_mode' => 'WAL',
            'synchronous' => 'NORMAL',
            'transaction_mode' => 'DEFERRED',
        ];
    }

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
            'options' => [],
        ];
    }

    private function applySqlitePragmas(TenantDatabase $db): void
    {
        if ($db->driver !== DatabaseDriver::SQLITE) {
            return;
        }

        try {
            DB::connection('operational')->statement('PRAGMA foreign_keys = ON');
            DB::connection('operational')->statement('PRAGMA busy_timeout = 5000');
            DB::connection('operational')->statement('PRAGMA journal_mode = WAL');
        } catch (Throwable $e) {
            // Pragmas are best-effort; the connection is usable even if they
            // silently fail (e.g. read-only replicas).
        }
    }
}
