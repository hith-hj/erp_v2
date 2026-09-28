<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ResolvesTenants;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Services\Database\DatabaseMigrator;
use Illuminate\Console\Command;
use Throwable;

/**
 * Run the operational migrations against a tenant's operational databases.
 *
 * By default every *active* operational database of every tenant is migrated —
 * each operational database is an independent schema, so each one needs its own run.
 */
final class TenantMigrateOperationalCommand extends Command
{
    use ResolvesTenants;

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
    protected $description = 'Run database/migrations/operational against the tenant operational databases';

    public function handle(DatabaseMigrator $migrator): int
    {
        $tenants = $this->resolveTenants();

        if ($tenants === null) {
            return self::FAILURE;
        }

        $databaseFilter = $this->option('database');
        $migrated = 0;
        $total = 0;

        foreach ($tenants as $tenant) {
            $databases = $tenant->databases()
                ->where('type', DatabaseType::OPERATIONAL)
                ->where('status', DatabaseStatus::ACTIVE)
                ->when(
                    is_string($databaseFilter) && $databaseFilter !== '',
                    fn ($query) => $query->whereKey($databaseFilter),
                )
                ->get();

            foreach ($databases as $database) {
                $total++;

                try {
                    $migrator->migrate($database);
                } catch (Throwable $e) {
                    $this->error('Tenant ['.$tenant->id.'] operational database ['.$database->id.']: '.$e->getMessage());

                    return self::FAILURE;
                }

                $this->info('Tenant ['.$tenant->id.'] operational database ['.$database->id.'] '.$database->name.': operational migrated.');
                $migrated++;
            }
        }

        $this->line($migrated.' operational database(s) migrated.');

        // A --database filter that matched nothing is a user error, not a
        // silent no-op: otherwise the command "succeeds" while doing nothing.
        if (is_string($databaseFilter) && $databaseFilter !== '' && $total === 0) {
            $this->error('Data source ['.$databaseFilter.'] not found among the active operational databases.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
