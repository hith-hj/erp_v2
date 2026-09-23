<?php

declare(strict_types=1);

namespace App\Actions\Databases;

use App\DTO\CreateTenantDTO;
use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Services\Database\PrimaryDatabaseManager;
use Database\Seeders\Primary\RbacSeeder;
use Database\Seeders\Primary\TenantSettingsSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

final class ProvisionPrimaryDatabase
{
    public function __construct(
        private PrimaryDatabaseManager $primaryManager,
    ) {}

    /**
     * Create the tenant's primary database, run the primary migrations, and
     * seed roles / permissions / settings.
     *
     * The database record is created in the PROVISIONING state and flipped to
     * ACTIVE on success.
     */
    public function handle(Tenant $tenant, CreateTenantDTO $dto): TenantDatabase
    {
        $driver = DatabaseDriver::tryFrom($dto->primaryDriver)
            ?? DatabaseDriver::SQLITE;

        // 1. Create the registry row.
        $db = $tenant->databases()->create([
            'name' => 'primary',
            'type' => DatabaseType::PRIMARY,
            'driver' => $driver,
            'status' => DatabaseStatus::PROVISIONING,
            'size_bytes' => 0,
        ]);

        // 2. Create the SQLite file (or leave placeholders for MySQL).
        if ($driver === DatabaseDriver::SQLITE) {
            $this->ensureSqliteFile($db, $tenant->id);
        }

        // 3. Configure the primary connection so migrations / seeds target
        //    this tenant's database.
        $this->primaryManager->configureFrom($db);

        // 4. Run the primary migrations.
        Artisan::call('migrate', [
            '--database' => 'primary',
            '--path' => [config('tenancy.migration_paths.primary')],
            '--force' => true,
        ]);

        // 5. Seed roles / permissions / settings.
        Artisan::call('db:seed', [
            '--class' => RbacSeeder::class,
            '--database' => 'primary',
            '--force' => true,
        ]);
        Artisan::call('db:seed', [
            '--class' => TenantSettingsSeeder::class,
            '--database' => 'primary',
            '--force' => true,
        ]);

        // 6. Mark ACTIVE.
        $db->update(['status' => DatabaseStatus::ACTIVE]);

        return $db->refresh();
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
