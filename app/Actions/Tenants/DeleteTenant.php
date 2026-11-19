<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Enums\TenantStatus;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Services\Database\TenantConnectionManager;
use App\Services\Tenancy\TenantSessionManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Tear a tenant down: status = deleting → close connections and drop MySQL
 * schemas → delete SQLite files → delete the central registry rows → status =
 * deleted.
 *
 * SQLite provisioning files are derived from ULIDs only
 * ({storage}/{tenantUlid}/{databaseUlid}.sqlite), never from request input
 * (Spec §11, §27).
 */
final class DeleteTenant
{
    public function __construct(
        private TenantConnectionManager $connections,
        private TenantSessionManager $sessions,
    ) {}

    /**
     * @return Tenant the tenant in its final `deleted` state
     */
    public function handle(Tenant $tenant): Tenant
    {
        DB::connection('central')->transaction(function () use ($tenant): void {
            $locked = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);
            abort_if($locked->databases()->where('status', DatabaseStatus::MIGRATING)->exists(), 409, 'Finish or recover database migration before deleting this tenant.');
            $locked->update(['status' => TenantStatus::DELETING]);
        });
        $tenantId = (string) $tenant->id;

        // Revoke first: once the tenant's databases are gone, an outstanding
        // session could no longer be resolved, so the only point at which
        // central can sign its users out is *before* the teardown.
        $this->sessions->revokeFor($tenant);

        // Capture file paths before the registry rows disappear.
        $paths = $tenant->databases()->whereNotNull('path')->pluck('path')->all();

        foreach ($tenant->databases()->get() as $database) {
            $this->destroyDatabase($database);
        }

        foreach ($paths as $path) {
            $this->deleteSqliteFile($path);
        }

        $this->removeTenantDirectory($tenantId);

        $tenant->databases()->delete();

        $tenant->update(['status' => TenantStatus::DELETED]);

        return $tenant->refresh();
    }

    private function destroyDatabase(TenantDatabase $database): void
    {
        // The connection must be closed *before* the file is touched: an open
        // SQLite handle (WAL sidecars included) blocks deletion on Windows.
        $this->connections->forget($database->type);

        $database->update(['status' => DatabaseStatus::DELETING]);

        if ($database->driver === DatabaseDriver::MYSQL) {
            app(\App\Services\Database\MysqlDatabaseProvisioner::class)->discard($database);
        }
    }

    private function deleteSqliteFile(string $path): void
    {
        foreach ([$path, $path.'-wal', $path.'-shm', $path.'-journal'] as $file) {
            try {
                File::delete($file);
            } catch (Throwable) {
                // A locked sidecar must not abort the teardown; the directory
                // sweep below is the final backstop.
            }
        }
    }

    private function removeTenantDirectory(string $tenantId): void
    {
        $root = (string) config('tenancy.storage_path', storage_path('app/tenants'));

        File::deleteDirectory($root.DIRECTORY_SEPARATOR.$tenantId);
    }
}
