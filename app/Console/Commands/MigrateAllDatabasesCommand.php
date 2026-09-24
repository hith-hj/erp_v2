<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Databases\MigrateTenantDatabase;
use App\Enums\DatabaseType;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Throwable;

final class MigrateAllDatabasesCommand extends Command
{
    protected $signature = 'tenancy:migrate-all
        {--tenant= : Refresh only this tenant ULID}
        {--fresh : Drop and recreate all database schemas}
        {--force : Confirm destructive database refresh}
        {--no-snapshot : Drop central registry metadata without restoring it}
        {--dry-run : List databases without running migrations}';

    protected $description = 'Migrate the central database and every tenant primary and operational database';

    public function handle(MigrateTenantDatabase $migrate): int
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

        $snapshot = $fresh && $snapshotEnabled ? $this->snapshotCentralRegistry() : null;
        if ($fresh && ! $snapshotEnabled) {
            $this->warn('Central registry snapshot disabled; tenant discovery cannot continue after central refresh.');
        }
        $tenants = $this->tenants();

        if ($tenants === null) {
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $failures = 0;
        $migrated = 0;

        $this->line('Central database:');
        $this->migrateCentral($fresh, $dryRun, $failures, $migrated);

        if ($fresh && $snapshot !== null) {
            $this->restoreCentralRegistry($snapshot);
        }

        foreach ($tenants as $tenant) {
            $this->line('Tenant ['.$tenant->id.'] '.$tenant->name.':');

            $primary = $tenant->databases()
                ->where('type', DatabaseType::PRIMARY)
                ->orderBy('created_at')
                ->first();

            if (! $primary instanceof TenantDatabase) {
                $this->warn('primary: not registered — skipped.');
            } else {
                $this->migrateDatabase($tenant, $primary, $migrate, $fresh, $dryRun, $failures, $migrated);
            }

            $operational = $tenant->databases()
                ->where('type', DatabaseType::OPERATIONAL)
                ->orderBy('created_at')
                ->get();

            if ($operational->isEmpty()) {
                $this->warn('  operational: none registered — skipped.');
            }

            foreach ($operational as $database) {
                $this->migrateDatabase($tenant, $database, $migrate, $fresh, $dryRun, $failures, $migrated);
            }
        }

        $this->newLine();
        $this->info($migrated.' database(s) migrated.');

        if ($failures > 0) {
            $this->error($failures.' database(s) failed.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function migrateCentral(bool $fresh, bool $dryRun, int &$failures, int &$migrated): void
    {
        if ($dryRun) {
            $this->line('  would run '.($fresh ? 'migrate:fresh' : 'migrate').' on connection central.');

            return;
        }

        try {
            Artisan::call($fresh ? 'migrate:fresh' : 'migrate', [
                '--database' => 'central',
                '--path' => [config('tenancy.migration_paths.central')],
                '--force' => true,
            ]);

            $this->info('  migrated.');
            $migrated++;
        } catch (Throwable $e) {
            $this->error('failed: '.$e->getMessage());
            $failures++;
        }
    }

    private function migrateDatabase(
        Tenant $tenant,
        TenantDatabase $database,
        MigrateTenantDatabase $migrate,
        bool $fresh,
        bool $dryRun,
        int &$failures,
        int &$migrated,
    ): void {
        $label = $database->type->value.' ['.$database->id.'] '.$database->name;

        if ($dryRun) {
            $this->line('would '.($fresh ? 'refresh ' : 'migrate ').$label.' ('.$database->status->value.').');

            return;
        }

        try {
            $fresh ? $migrate->refresh($database) : $migrate->handle($database);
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
            'tenants' => $connection->table('tenants')->get()->map(fn ($row): array => (array) $row)->all(),
            'tenant_domains' => $connection->table('tenant_domains')->get()->map(fn ($row): array => (array) $row)->all(),
            'tenant_databases' => $connection->table('tenant_databases')->get()->map(fn ($row): array => (array) $row)->all(),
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

    /**
     * @return array<int, Tenant>|null
     */
    private function tenants(): ?array
    {
        $tenantId = $this->option('tenant');

        if (! is_string($tenantId) || $tenantId === '') {
            return Tenant::query()->orderBy('id')->get()->all();
        }

        $tenant = Tenant::query()->find($tenantId);

        if (! $tenant instanceof Tenant) {
            $this->error('Tenant ['.$tenantId.'] does not exist.');

            return null;
        }

        return [$tenant];
    }
}
