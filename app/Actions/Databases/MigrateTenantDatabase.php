<?php

declare(strict_types=1);

namespace App\Actions\Databases;

use App\Exceptions\TenantException;
use App\Models\Central\TenantDatabase;
use App\Services\Database\OperationalDatabaseManager;
use App\Services\Database\PrimaryDatabaseManager;
use Illuminate\Support\Facades\Artisan;

/**
 * Run the tenancy migrations on a provisioned database (Step 9.2).
 *
 * The dynamic `primary`/`operational` connection is rebound to the target
 * record via `configureFrom()` (no active-status requirement — targets are
 * still `provisioning` while being migrated), then the matching migration
 * directory from `config('tenancy.migration_paths.*')` is executed.
 */
final class MigrateTenantDatabase
{
    public function __construct(
        private PrimaryDatabaseManager $primaryManager,
        private OperationalDatabaseManager $operationalManager,
    ) {}

    public function handle(TenantDatabase $database): void
    {
        $path = match ($database->type->value) {
            'primary' => (string) config('tenancy.migration_paths.primary'),
            'operational' => (string) config('tenancy.migration_paths.operational'),
            default => throw new TenantException(
                'Unknown database type ['.$database->type->value.'].'
            ),
        };

        $connection = match ($database->type->value) {
            'primary' => 'primary',
            'operational' => 'operational',
        };

        if ($connection === 'primary') {
            $this->primaryManager->configureFrom($database);
        } else {
            $this->operationalManager->configureFrom($database);
        }

        Artisan::call('migrate', [
            '--database' => $connection,
            '--path' => [$path],
            '--force' => true,
        ]);
    }

    public function refresh(TenantDatabase $database): void
    {
        if ($database->driver->value === 'sqlite' && $database->path !== null) {
            \Illuminate\Support\Facades\File::ensureDirectoryExists(dirname($database->path));

            if (! file_exists($database->path)) {
                \Illuminate\Support\Facades\File::put($database->path, '');
            }
        }

        $this->configure($database);

        Artisan::call('migrate:fresh', [
            '--database' => $database->type->value,
            '--path' => [$this->migrationPath($database)],
            '--force' => true,
        ]);
    }

    private function configure(TenantDatabase $database): void
    {
        if ($database->type->value === 'primary') {
            $this->primaryManager->configureFrom($database);
        } else {
            $this->operationalManager->configureFrom($database);
        }
    }

    private function migrationPath(TenantDatabase $database): string
    {
        return match ($database->type->value) {
            'primary' => (string) config('tenancy.migration_paths.primary'),
            'operational' => (string) config('tenancy.migration_paths.operational'),
            default => throw new TenantException(
                'Unknown database type ['.$database->type->value.'].'
            ),
        };
    }
}
