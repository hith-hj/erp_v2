<?php

declare(strict_types=1);

namespace App\Actions\Databases;

use App\DTO\CreateTenantDTO;
use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\User as PrimaryUser;
use App\Models\Primary\UserDatabaseAccess;
use App\Services\Database\OperationalDatabaseManager;
use Database\Seeders\Operational\MaterialSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

final class ProvisionDataSource
{
    public function __construct(
        private OperationalDatabaseManager $operationalManager,
    ) {}

    /**
     * Provision a new operational data-source for a tenant and grant access
     * to the specified user (Steps 9.2–9.3).
     *
     * This is used when a tenant admin adds an additional operational database
     * (the default database is provisioned by DatabaseProvisioner).
     *
     * Plan limits are enforced *before* anything is created (fail closed), so
     * a tenant that has reached its plan cap can never provision another
     * database. The user must already exist in the tenant's primary database:
     * Primary User rows carry no `tenant_id` column (tenancy is the `primary`
     * connection itself), so membership is verified by re-reading the user
     * from the tenant's own primary database.
     */
    public function handle(
        Tenant $tenant,
        CreateTenantDTO $dto,
        PrimaryUser $user,
    ): TenantDatabase {
        $this->operationalManager->checkPlanLimits($tenant);

        $this->assertUserBelongsToTenant($tenant, $user);

        $driver = DatabaseDriver::tryFrom($dto->operationalDriver)
            ?? DatabaseDriver::SQLITE;

        // 1. Create the registry row.
        $db = $tenant->databases()->create([
            'name' => 'operational-'.Str::ulid(),
            'type' => DatabaseType::OPERATIONAL,
            'driver' => $driver,
            'is_default' => false,
            'status' => DatabaseStatus::PROVISIONING,
            'size_bytes' => 0,
        ]);

        // 2. Create the SQLite file.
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

        // 7. Grant the user access to this data-source.
        UserDatabaseAccess::create([
            'user_id' => $user->id,
            'tenant_database_id' => $db->id,
        ]);

        // 8. Mark ACTIVE.
        $db->update(['status' => DatabaseStatus::ACTIVE]);

        return $db->refresh();
    }

    /**
     * Verify the granting user lives in this tenant's primary database.
     */
    private function assertUserBelongsToTenant(Tenant $tenant, PrimaryUser $user): void
    {
        $primary = $tenant->primaryDatabase();

        if ($primary === null || $primary->status->value !== 'active') {
            throw new RuntimeException(
                'Tenant ['.$tenant->name.'] has no active primary database.',
            );
        }

        $exists = PrimaryUser::query()->whereKey($user->id)->exists();

        if (! $exists) {
            throw new RuntimeException(
                'User ['.$user->id.'] does not belong to tenant ['.$tenant->name.'].',
            );
        }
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
