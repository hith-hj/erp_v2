<?php

declare(strict_types=1);

namespace App\Actions\Databases;

use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Services\Database\DatabaseMigrator;
use App\Services\Database\TenantConnectionManager;
use Illuminate\Support\Str;

/**
 * Provision one tenant database, of any type, end to end.
 *
 * This is the single primitive behind every database the system creates. It
 * replaces three near-identical copies (ProvisionPrimaryDatabase,
 * ProvisionOperationalDatabase and ProvisionDataSource) that differed only in
 * which type they hard-coded and which seeders they ran — differences that
 * {@see \App\Services\Database\TenantConnectionFactory} already derives from
 * the type.
 *
 * The pipeline is identical for every type:
 *   1. write the registry row in `provisioning` state,
 *   2. create the SQLite file (MySQL schemas are created out of band),
 *   3. migrate and seed the new schema,
 *   4. refresh the recorded size,
 *   5. flip the row to `active`.
 *
 * Deliberately **not** included: plan-limit checks and default-flag
 * bookkeeping. Those belong to the use case that decides *why* this database
 * is being created — {@see AddOperationalDatabase} for an extra data source on
 * an existing tenant, {@see \App\Services\Database\TenantProvisioner} while
 * creating a whole tenant. Keeping them out is what guarantees the limit is
 * checked *before* anything is created.
 */
final class ProvisionTenantDatabase
{
    public function __construct(
        private DatabaseMigrator $migrator,
        private TenantConnectionManager $connections,
    ) {}

    public function handle(
        Tenant $tenant,
        DatabaseType $type,
        DatabaseDriver $driver = DatabaseDriver::SQLITE,
        bool $isDefault = false,
        ?string $name = null,
    ): TenantDatabase {
        // 1. Registry row. Starts `provisioning`: an interrupted run must be
        //    visibly incomplete rather than look usable.
        $database = TenantDatabase::create([
            'tenant_id' => $tenant->id,
            'name' => $name ?? $this->defaultName($type, $isDefault),
            'type' => $type,
            'driver' => $driver,
            'is_default' => $isDefault,
            'status' => DatabaseStatus::PROVISIONING,
            'size_bytes' => 0,
        ]);

        // 2–3. Create the target and bring its schema up to date. The migrator
        //      owns the connection binding, the file creation and the seeders.
        $this->migrator->migrate($database->refresh(), seed: true);

        // 4–5. Record reality, then publish.
        $this->connections->refreshSize($database);
        $database->update(['status' => DatabaseStatus::ACTIVE]);

        return $database->refresh();
    }

    /**
     * A readable default name. Generated names use a ULID and are never
     * derived from request input.
     */
    private function defaultName(DatabaseType $type, bool $isDefault): string
    {
        return match (true) {
            $type === DatabaseType::PRIMARY => 'primary',
            $isDefault => 'default',
            default => 'operational-'.Str::ulid(),
        };
    }
}
