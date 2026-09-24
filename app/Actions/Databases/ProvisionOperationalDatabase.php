<?php

declare(strict_types=1);

namespace App\Actions\Databases;

use App\DTO\CreateTenantDTO;
use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Services\Database\OperationalDatabaseManager;
use Database\Seeders\Operational\MaterialSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

final class ProvisionOperationalDatabase
{
    public function __construct(
        private OperationalDatabaseManager $operationalManager,
    ) {}

    /**
     * Create an operational database for a tenant, run the operational
     * migrations, seed materials, and refresh the recorded size.
     *
     * The caller is responsible for enforcing plan limits before invoking this
     * action (the DatabaseProvisioner does so). The database record is created
     * in the PROVISIONING state and flipped to ACTIVE on success.
     */
    public function handle(
        Tenant $tenant,
        CreateTenantDTO $dto,
        bool $isDefault = false,
    ): TenantDatabase {
        return $this->provision(
            $tenant,
            $this->resolveDriver($dto->operationalDriver),
            $isDefault,
        );
    }

    /**
     * Provision an operational database for an explicit driver value
     * (Step 11.3 / Step 13.4).
     *
     * Convenience entry point for callers that are not provisioning a whole
     * tenant and therefore have no {@see CreateTenantDTO} — central database
     * management and `tenant:database:add`. Plan limits are the caller's
     * responsibility here; {@see AddOperationalDatabase} owns them.
     */
    public function forDriver(
        Tenant $tenant,
        string $driver,
        bool $isDefault = false,
        ?string $name = null,
    ): TenantDatabase {
        return $this->provision($tenant, $this->resolveDriver($driver), $isDefault, $name);
    }

    private function provision(
        Tenant $tenant,
        DatabaseDriver $driver,
        bool $isDefault,
        ?string $name = null,
    ): TenantDatabase {
        // 1. Create the registry row.
        $db = TenantDatabase::create([
            'tenant_id' => $tenant->id,
            'name' => $name ?? ($isDefault ? 'default' : 'operational-'.Str::ulid()),
            'type' => DatabaseType::OPERATIONAL,
            'driver' => $driver,
            'is_default' => $isDefault,
            'status' => DatabaseStatus::PROVISIONING,
            'size_bytes' => 0,
        ]);

        // 2. Create the SQLite file (or leave placeholders for MySQL).
        if ($driver === DatabaseDriver::SQLITE) {
            $this->ensureSqliteFile($db, $tenant->id);
        }

        // 3. Configure the operational connection.
        $this->operationalManager->configureFrom($db);

        // 4. Run the operational migrations.
        Artisan::call('migrate', [
            '--database' => 'operational',
            '--path' => [config('tenancy.migration_paths.operational')],
            '--force' => true,
        ]);

        // 5. Seed the sample materials.
        Artisan::call('db:seed', [
            '--class' => MaterialSeeder::class,
            '--database' => 'operational',
            '--force' => true,
        ]);

        // 6. Refresh the recorded size from the file.
        $this->operationalManager->refreshSize($db);

        // 7. Mark ACTIVE.
        $db->update(['status' => DatabaseStatus::ACTIVE]);

        return $db->refresh();
    }

    private function resolveDriver(string $driver): DatabaseDriver
    {
        return DatabaseDriver::tryFrom($driver) ?? DatabaseDriver::SQLITE;
    }

    private function ensureSqliteFile(TenantDatabase $db, string $tenantId): void
    {
        $root = config('tenancy.storage_path', storage_path('app/tenants'));
        $directory = $root.DIRECTORY_SEPARATOR.$tenantId;
        $path = $directory.DIRECTORY_SEPARATOR.$db->id.'.sqlite';

        File::ensureDirectoryExists($directory);
        File::put($path, '');

        $db->update(['path' => $path]);
    }
}
