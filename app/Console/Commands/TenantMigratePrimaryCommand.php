<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\ResolvesTenants;
use App\Enums\DatabaseStatus;
use App\Services\Database\DatabaseMigrator;
use Illuminate\Console\Command;
use Throwable;

/**
 * Run the tenant primary migrations.
 *
 * With `--tenant=` only that tenant is migrated; without it every tenant that
 * has an *active* primary database is migrated. Tenants whose primary
 * database is missing or not active are reported and skipped — the command
 * never silently migrates a database it did not find.
 */
final class TenantMigratePrimaryCommand extends Command
{
    use ResolvesTenants;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tenant:migrate-primary
        {--tenant= : Migrate only this tenant ULID (defaults to every tenant)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Run database/migrations/primary against the tenant primary databases';

    public function handle(DatabaseMigrator $migrator): int
    {
        $tenants = $this->resolveTenants();

        if ($tenants === null) {
            return self::FAILURE;
        }

        $migrated = 0;

        foreach ($tenants as $tenant) {
            $primary = $tenant->primaryDatabase();

            if ($primary === null) {
                $this->warn('Tenant ['.$tenant->id.'] '.$tenant->name.': no primary database — skipped.');

                continue;
            }

            if ($primary->status !== DatabaseStatus::ACTIVE) {
                $this->warn('Tenant ['.$tenant->id.'] '.$tenant->name.': primary database is ['.$primary->status->value.'] — skipped.');

                continue;
            }

            try {
                $migrator->migrate($primary);
            } catch (Throwable $e) {
                $this->error('Tenant ['.$tenant->id.'] '.$tenant->name.': '.$e->getMessage());

                return self::FAILURE;
            }

            $this->info('Tenant ['.$tenant->id.'] '.$tenant->name.': primary migrated.');
            $migrated++;
        }

        $this->line($migrated.' of '.count($tenants).' tenant(s) migrated.');

        return self::SUCCESS;
    }
}
