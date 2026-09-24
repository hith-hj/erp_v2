<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Databases\MigrateTenantDatabase;
use App\Enums\DatabaseStatus;
use App\Models\Central\Tenant;
use Illuminate\Console\Command;
use Throwable;

/**
 * Run the operational migrations against a tenant's data sources
 * (Step 13.3 / Spec §21).
 *
 * By default every *active* operational database of every tenant is migrated —
 * each data source is an independent schema, so each one needs its own run.
 */
final class TenantMigrateOperationalCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tenant:migrate-operational
        {--tenant= : Migrate only this tenant ULID (defaults to every tenant)}
        {--database= : Migrate only this tenant_databases ULID}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Run database/migrations/operational against the tenant operational data sources';

    public function handle(MigrateTenantDatabase $migrate): int
    {
        $tenants = $this->tenants();

        if ($tenants === null) {
            return self::FAILURE;
        }

        $databaseFilter = $this->option('database');
        $migrated = 0;
        $total = 0;

        foreach ($tenants as $tenant) {
            $databases = $tenant->databases()
                ->where('type', 'operational')
                ->where('status', DatabaseStatus::ACTIVE)
                ->when(
                    is_string($databaseFilter) && $databaseFilter !== '',
                    fn ($query) => $query->whereKey($databaseFilter),
                )
                ->get();

            if ($databases->isEmpty() && is_string($databaseFilter) && $databaseFilter !== '') {
                continue;
            }

            foreach ($databases as $database) {
                $total++;

                try {
                    $migrate->handle($database);
                } catch (Throwable $e) {
                    $this->error('Tenant ['.$tenant->id.'] data-source ['.$database->id.']: '.$e->getMessage());

                    return self::FAILURE;
                }

                $this->info('Tenant ['.$tenant->id.'] data-source ['.$database->id.'] '.$database->name.': operational migrated.');
                $migrated++;
            }
        }

        $this->line($migrated.' operational database(s) migrated.');

        if (is_string($databaseFilter) && $databaseFilter !== '' && $total === 0) {
            $this->error('Data source ['.$databaseFilter.'] not found among the active operational databases.');

            return self::FAILURE;
        }

        return self::SUCCESS;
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
