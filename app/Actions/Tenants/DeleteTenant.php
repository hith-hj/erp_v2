<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Enums\TenantStatus;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Tear down a tenant (Step 9.2).
 *
 * Flow: status = deleting → drop MySQL primary/operational schemas (SQLite
 * files are removed instead) → remove tenant SQLite files/directory →
 * delete the central `tenant_databases` rows → status = deleted.
 *
 * SQLite provisioning files are derived from ULIDs only
 * ({storage}/{tenantUlid}/{databaseUlid}.sqlite), never from request input
 * (Spec §11, §27).
 */
final class DeleteTenant
{
    /**
     * @return Tenant the tenant in its final `deleted` state
     */
    public function handle(Tenant $tenant): Tenant
    {
        $tenant->update(['status' => TenantStatus::DELETING]);
        $tenantId = (string) $tenant->id;

        // Capture file paths before the registry rows disappear: destroyDatabase
        // only flips status (the rows are deleted afterwards), so collect the
        // paths up-front for the final directory sweep.
        $paths = $tenant->databases()->whereNotNull('path')->pluck('path')->all();

        foreach ($tenant->databases()->get() as $database) {
            $this->destroyDatabase($database);
        }

        foreach ($paths as $path) {
            File::delete($path);
            File::delete($path.'-wal');
            File::delete($path.'-shm');
            File::delete($path.'-journal');
        }

        $this->removeTenantFiles($tenantId);

        $tenant->databases()->delete();

        $tenant->update(['status' => TenantStatus::DELETED]);

        return $tenant->refresh();
    }

    private function destroyDatabase(TenantDatabase $database): void
    {
        // Tear down the matching dynamic connection *before* touching the
        // file: an open SQLite handle (WAL sidecars included) blocks deletion
        // on Windows. `disconnect()` closes the PDO handle; `purge()` drops
        // the resolved instance so the next request reconnects cleanly.
        if ($database->type === DatabaseType::PRIMARY) {
            try {
                DB::connection('primary')->disconnect();
            } catch (Throwable) {
                // The connection may never have been opened — tearing down an
                // unopened connection is a no-op.
            }
            DB::purge('primary');
        } else {
            try {
                DB::connection('operational')->disconnect();
            } catch (Throwable) {
                // See above.
            }
            DB::purge('operational');
        }

        $database->update(['status' => DatabaseStatus::DELETING]);

        if ($database->driver === DatabaseDriver::MYSQL && $database->database !== null) {
            $this->dropMysqlSchema($database->database);
        }
    }

    private function dropMysqlSchema(string $schema): void
    {
        DB::connection(config('tenancy.provisioning_connection', 'mysql'))
            ->statement('DROP DATABASE IF EXISTS `'.str_replace('`', '``', $schema).'`');
    }

    private function removeTenantFiles(string $tenantId): void
    {
        $root = (string) config('tenancy.storage_path', storage_path('app/tenants'));

        File::deleteDirectory($root.DIRECTORY_SEPARATOR.$tenantId);
    }
}
