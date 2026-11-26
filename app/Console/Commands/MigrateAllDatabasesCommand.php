<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ResolvesTenants;
use App\Enums\DatabaseType;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Services\Database\DatabaseMigrator;
use Illuminate\Console\Command;
use Illuminate\Database\SQLiteDatabaseDoesNotExistException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Migrate the central registry and every tenant primary and operational
 * database in one pass.
 *
 * `--fresh` is a full rebuild, so the central registry is snapshotted before
 * the wipe and restored afterwards — otherwise tenant discovery would find
 * nothing to migrate.
 */
final class MigrateAllDatabasesCommand extends Command
{
    use ResolvesTenants;

    protected $signature = 'tenancy:migrate-all
        {--tenant= : Refresh only this tenant ULID}
        {--fresh : Drop and recreate all database schemas}
        {--force : Confirm destructive database refresh}
        {--no-snapshot : Drop central registry metadata without restoring it}
        {--dry-run : List databases without running migrations}
        {--seed : Seed central and tenant databases after migrating}';

    protected $description = 'Migrate the central database and every tenant primary and operational database';

    public function handle(DatabaseMigrator $migrator): int
    {
        $fresh = (bool) $this->option('fresh');
        $snapshotEnabled = ! (bool) $this->option('no-snapshot');

        if ($fresh && is_string($this->option('tenant')) && $this->option('tenant') !== '') {
            $this->error('--tenant cannot be combined with --fresh; refreshes always rebuild the central registry.');

            return self::INVALID;
        }

        if ($fresh && ! $this->option('force')) {
            $this->error('--force is required with --fresh because all schemas and data will be dropped.');

            return self::INVALID;
        }

        $dryRun = (bool) $this->option('dry-run');
        if ($fresh && ! $snapshotEnabled) {
            $this->warn('Central registry snapshot disabled; tenant discovery cannot continue after central refresh.');
        }

        $snapshot = null;
        $tenants = [];
        if ($fresh || $dryRun) {
            try {
                $registryExists = $this->centralRegistryExists();
                if ($registryExists) {
                    $tenants = $this->resolveTenants();
                    if ($fresh && ! $dryRun && $snapshotEnabled) {
                        $snapshot = $this->snapshotCentralRegistry();
                    }
                } elseif (filled($this->option('tenant'))) {
                    $this->error('The central registry must be initialized before selecting a tenant.');

                    return self::FAILURE;
                }
            } catch (Throwable $e) {
                $this->error('Could not read the central registry: '.$e->getMessage());

                return self::FAILURE;
            }
        }

        if ($tenants === null) {
            return self::FAILURE;
        }
        $failures = 0;
        $migrated = 0;

        $this->line('Central database:');
        $this->migrateCentral($fresh, $dryRun, $failures, $migrated);
        if ($failures > 0) {
            return self::FAILURE;
        }

        if ($snapshot !== null) {
            $this->restoreCentralRegistry($snapshot);
        }

        if (! $fresh && ! $dryRun) {
            $tenants = $this->resolveTenants();
            if ($tenants === null) {
                return self::FAILURE;
            }
        }

        foreach ($tenants as $tenant) {
            $this->line('Tenant ['.$tenant->id.'] '.$tenant->name.':');
            $this->migrateTenant($tenant, $migrator, $fresh, $dryRun, $failures, $migrated);
        }

        $this->newLine();
        $this->info($migrated.' database(s) migrated.');

        if ($failures > 0) {
            $this->error($failures.' database(s) failed.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function centralRegistryExists(): bool
    {
        try {
            $connection = DB::connection('central');
            $connection->getPdo();
        } catch (SQLiteDatabaseDoesNotExistException) {
            return false;
        }

        $schema = $connection->getSchemaBuilder();
        $hasTenants = $schema->hasTable('tenants');
        if ($hasTenants !== $schema->hasTable('tenant_databases')) {
            throw new RuntimeException('The central registry is incomplete.');
        }

        return $hasTenants;
    }

    private function migrateTenant(
        Tenant $tenant,
        DatabaseMigrator $migrator,
        bool $fresh,
        bool $dryRun,
        int &$failures,
        int &$migrated,
    ): void {
        $primary = $tenant->databases()
            ->where('type', DatabaseType::PRIMARY)
            ->orderBy('created_at')
            ->first();

        if (! $primary instanceof TenantDatabase) {
            $this->warn('primary: not registered — skipped.');
        } else {
            $this->migrateDatabase($migrator, $primary, $fresh, $dryRun, $failures, $migrated);
        }

        $operational = $tenant->databases()
            ->where('type', DatabaseType::OPERATIONAL)
            ->orderBy('created_at')
            ->get();

        if ($operational->isEmpty()) {
            $this->warn('  operational: none registered — skipped.');
        }

        foreach ($operational as $database) {
            $this->migrateDatabase($migrator, $database, $fresh, $dryRun, $failures, $migrated);
        }
    }

    private function migrateCentral(bool $fresh, bool $dryRun, int &$failures, int &$migrated): void
    {
        if ($dryRun) {
            $this->line('  would run database/migrations/central with '.($fresh ? 'migrate:fresh' : 'migrate').' on connection central.');

            if ($this->option('seed')) {
                $this->line('  would seed central data.');
            }

            return;
        }

        try {
            $status = Artisan::call($fresh ? 'migrate:fresh' : 'migrate', [
                '--database' => 'central',
                '--path' => [config('tenancy.migration_paths.central')],
                '--force' => true,
            ]);
            if ($status !== self::SUCCESS) {
                throw new RuntimeException(mb_trim(Artisan::output()) ?: 'Central migration failed.');
            }
            $this->info('  migrated.');

            if ($this->option('seed')) {
                $status = Artisan::call('db:seed', [
                    '--database' => 'central',
                    '--class' => 'Database\\Seeders\\DatabaseSeeder',
                    '--force' => true,
                ]);
                if ($status !== self::SUCCESS) {
                    throw new RuntimeException(mb_trim(Artisan::output()) ?: 'Central seeding failed.');
                }
                $this->info('  Seeded');
            }

            $migrated++;
        } catch (Throwable $e) {
            $this->error('failed: '.$e->getMessage());
            $failures++;
        }
    }

    private function migrateDatabase(
        DatabaseMigrator $migrator,
        TenantDatabase $database,
        bool $fresh,
        bool $dryRun,
        int &$failures,
        int &$migrated,
    ): void {
        $label = $database->type->value.' ['.$database->id.'] '.$database->name;

        if ($dryRun) {
            $this->line('would '.($fresh ? 'refresh ' : 'migrate ').$label.' ('.$database->status->value.').');
            if ($this->option('seed')) {
                $this->line('  would seed '.$label.'.');
            }

            return;
        }

        try {
            $seed = (bool) $this->option('seed');
            $fresh ? $migrator->refresh($database, seed: $seed) : $migrator->migrate($database, seed: $seed);
            $this->info('  '.($fresh ? 'refreshed ' : 'migrated ').$label.'.');
            $migrated++;
        } catch (Throwable $e) {
            $this->error('  failed '.$label.': '.$e->getMessage());
            $failures++;
        }
    }

    /**
     * @return array<string, array<int, array<string, mixed>>>
     */
    private function snapshotCentralRegistry(): array
    {
        $connection = DB::connection('central');

        return [
            'plans' => $connection->table('plans')->get()->map(fn ($row): array => (array) $row)->all(),
            'features' => $connection->table('features')->get()->map(fn ($row): array => (array) $row)->all(),
            'tenants' => $connection->table('tenants')->get()->map(fn ($row): array => (array) $row)->all(),
            'tenant_domains' => $connection->table('tenant_domains')->get()->map(fn ($row): array => (array) $row)->all(),
            'tenant_databases' => $connection->table('tenant_databases')->get()->map(fn ($row): array => (array) $row)->all(),
            // Subscription history is real money data: a `migrate:fresh` that
            // silently dropped it would erase every purchase this tenant ever
            // made, so it is snapshotted and restored like the tenant itself.
            'tenant_subscriptions' => $connection->table('tenant_subscriptions')->get()->map(fn ($row): array => (array) $row)->all(),
            'subscription_extensions' => $connection->table('subscription_extensions')->get()->map(fn ($row): array => (array) $row)->all(),
        ];
    }

    /**
     * @param  array<string, array<int, array<string, mixed>>>  $snapshot
     */
    private function restoreCentralRegistry(array $snapshot): void
    {
        $connection = DB::connection('central');

        foreach ($snapshot as $table => $rows) {
            foreach (array_chunk($rows, 100) as $chunk) {
                $connection->table($table)->insert($chunk);
            }
        }
    }
}
