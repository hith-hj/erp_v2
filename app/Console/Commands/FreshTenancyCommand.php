<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Tenants\DeleteTenant;
use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Models\Central\OperationalDatabaseMigration;
use App\Models\Central\Tenant;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\VisualTestSeeder;
use Illuminate\Console\Command;
use Illuminate\Database\SQLiteDatabaseDoesNotExistException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDOException;
use RuntimeException;
use Throwable;

/** Destructive development reset. Preserve registry credentials until cleanup succeeds. */
final class FreshTenancyCommand extends Command
{
    protected $signature = 'tenancy:fresh
        {--force : Confirm deletion of registered tenant databases and central data}
        {--dry-run : Preview the reset without changing databases}
        {--no-visual : Do not provision the visual test tenant}';

    protected $description = 'Clean up registered tenant resources, rebuild central once and seed a fresh development workspace';

    public function handle(DeleteTenant $delete): int
    {
        if (! app()->environment('local', 'testing')) {
            $this->error('This reset is available only in local and testing environments.');

            return self::FAILURE;
        }
        $preview = (bool) $this->option('dry-run');
        if (! $preview && ! $this->option('force')) {
            $this->error('--force is required: this deletes central data and all registered tenant databases.');

            return self::INVALID;
        }

        try {
            $connection = DB::connection('central');
            $schema = $connection->getSchemaBuilder();
            try {
                $connection->getPdo();
                $databaseExists = true;
            } catch (SQLiteDatabaseDoesNotExistException) {
                $databaseExists = false;
            }
            $hasTenants = $databaseExists && $schema->hasTable('tenants');
            $hasDatabases = $databaseExists && $schema->hasTable('tenant_databases');
            if ($hasTenants !== $hasDatabases) {
                throw new RuntimeException('Central registry is incomplete. Repair it before resetting so tenant resources can be discovered.');
            }
            $tenants = $hasTenants ? Tenant::query()->with('databases')->orderBy('id')->get() : collect();
            if (($databaseExists && $schema->hasTable('operational_database_migrations') && OperationalDatabaseMigration::query()->whereIn('status', ['queued', 'running', 'recovery_required'])->exists())
                || $tenants->flatMap->databases->contains(fn ($database) => $database->status === DatabaseStatus::MIGRATING)) {
                throw new RuntimeException('Finish, cancel or recover pending database migrations before resetting.');
            }
            // Validate every generated path before deleting the first tenant.
            foreach ($tenants as $tenant) {
                $this->validatePaths($tenant);
            }
            foreach ($tenants as $tenant) {
                $this->line(($preview ? 'Would remove' : 'Removing').' tenant '.$tenant->id.' and '.$tenant->databases->count().' registered database(s).');
                if (! $preview) {
                    $delete->handle($tenant);
                    clearstatcache();
                    if (file_exists(tenants_storage_path($tenant->id))) {
                        throw new RuntimeException('Tenant files remain after cleanup; central registry was not rebuilt.');
                    }
                }
            }
            if ($preview) {
                $this->line('Would rebuild central once and run the system seeder.');
                if (! $this->option('no-visual')) {
                    $this->line('Would provision the visual test tenant.');
                }

                return self::SUCCESS;
            }
            $this->executeStep('migrate:fresh', [
                '--database' => 'central', '--path' => [config('tenancy.migration_paths.central')], '--force' => true,
            ]);
            $this->executeStep('db:seed', ['--database' => 'central', '--class' => DatabaseSeeder::class, '--force' => true]);
            if (! $this->option('no-visual')) {
                $this->executeStep('db:seed', ['--database' => 'central', '--class' => VisualTestSeeder::class, '--force' => true]);
            }
            $this->info('Development workspace reset complete.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            // Retain the registry on cleanup failure; never continue blindly to a central wipe.
            $this->error($exception instanceof RuntimeException && ! $exception instanceof PDOException
                ? $exception->getMessage() : 'Reset failed. Check database connectivity and cleanup permissions.');

            return self::FAILURE;
        }
    }

    private function validatePaths(Tenant $tenant): void
    {
        if (! Str::isUlid($tenant->id)) {
            throw new RuntimeException('Refusing cleanup for an invalid tenant identifier.');
        }
        $directory = tenants_storage_path($tenant->id);
        $root = realpath(tenants_storage_path());
        if (is_link($directory) || (is_dir($directory) && ($root === false || realpath(dirname(realpath($directory))) !== $root))) {
            throw new RuntimeException('Refusing cleanup outside the configured tenant storage root.');
        }
        foreach ($tenant->databases as $database) {
            if ($database->driver === DatabaseDriver::SQLITE
                && (! Str::isUlid($database->id)
                    || ($database->path !== null && $database->path !== tenants_storage_path($tenant->id, $database->id.'.sqlite'))
                    || ($database->path === null && filled($database->database)))) {
                throw new RuntimeException('Refusing cleanup for a SQLite database outside its generated path.');
            }
        }
    }

    private function executeStep(string $command, array $arguments): void
    {
        $status = Artisan::call($command, $arguments);
        $this->output->write(Artisan::output());
        if ($status !== self::SUCCESS) {
            throw new RuntimeException('Reset stopped: '.$command.' failed.');
        }
    }
}
