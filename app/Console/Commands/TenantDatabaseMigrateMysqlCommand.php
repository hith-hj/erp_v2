<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Databases\MigrateOperationalDatabaseToMysql;
use App\Models\Central\Tenant;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

final class TenantDatabaseMigrateMysqlCommand extends Command
{
    protected $signature = 'tenant:database:migrate-mysql
        {--tenant= : Tenant ULID}
        {--database= : Operational database ULID}
        {--execute : Pause, copy, verify and switch this database}
        {--rollback : Recover an interrupted migration before cutover}';

    protected $description = 'Explicitly migrate one SQLite operational database to MySQL, or recover an interrupted attempt';

    public function handle(MigrateOperationalDatabaseToMysql $migrate): int
    {
        $tenant = Tenant::query()->find((string) $this->option('tenant'));
        if ($tenant === null || ! $this->option('database') || ((bool) $this->option('execute') === (bool) $this->option('rollback'))) {
            $this->error('Provide --tenant, --database, and exactly one of --execute or --rollback.');

            return self::INVALID;
        }
        try {
            $result = $migrate->handle($tenant, (string) $this->option('database'), (bool) $this->option('rollback'));
            $this->info('Migration '.$result->id.': '.$result->status.'; phase: '.$result->phase.'.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            // Query exceptions may contain copied business data; do not print their SQL.
            $this->error(get_class($exception) === RuntimeException::class ? $exception->getMessage() : 'Migration could not proceed. Check database state and provisioning configuration.');

            return self::FAILURE;
        }
    }
}
