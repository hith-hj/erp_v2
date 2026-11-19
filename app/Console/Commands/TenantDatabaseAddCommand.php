<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Databases\AddOperationalDatabase;
use App\Exceptions\PlanLimitExceededException;
use App\Exceptions\TenantException;
use App\Models\Central\Tenant;
use Illuminate\Console\Command;

/**
 * Add an operational database to a tenant from the command line.
 *
 * Delegates to the same {@see AddOperationalDatabase} the central UI uses, so
 * both paths share one plan-limit gate: the cap is checked *before* anything
 * is created and a tenant already at its limit is left untouched.
 */
final class TenantDatabaseAddCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tenant:database:add
        {--tenant= : Tenant ULID to add the database to}
        {--driver= : Optional driver assertion; must match the tenant operational driver}
        {--name= : Optional name for the new database}
        {--default : Make this the tenant default operational database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create an operational database for an existing tenant and migrate it';

    public function handle(AddOperationalDatabase $addDatabase): int
    {
        $tenantId = (string) $this->option('tenant');
        $name = $this->option('name');

        if ($tenantId === '') {
            $this->error('--tenant is required.');

            return self::INVALID;
        }

        $tenant = Tenant::query()->find($tenantId);

        if (! $tenant instanceof Tenant) {
            $this->error('Tenant ['.$tenantId.'] does not exist.');

            return self::FAILURE;
        }

        $driver = $tenant->operational_database_driver;
        if ($this->option('driver') !== null && $this->option('driver') !== $driver->value) {
            $this->error('The driver must match the operational database driver configured on the tenant.');

            return self::INVALID;
        }

        try {
            $database = $addDatabase->handle(
                $tenant,
                $driver,
                is_string($name) && $name !== '' ? $name : null,
                (bool) $this->option('default'),
            );
        } catch (PlanLimitExceededException|TenantException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Created operational database ['.$database->id.'] '.$database->name.' ('.$database->driver->value.') — status: '.$database->status->value);

        if ($database->path !== null) {
            $this->line('Path: '.$database->path);
        }

        return self::SUCCESS;
    }
}
