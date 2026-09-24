<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Databases\AddOperationalDatabase;
use App\Enums\DatabaseDriver;
use App\Exceptions\PlanLimitExceededException;
use App\Exceptions\TenantException;
use App\Models\Central\Tenant;
use Illuminate\Console\Command;

/**
 * Add an operational data source to a tenant from the command line
 * (Step 13.4 / Spec §21).
 *
 * Uses the same plan-limit gate as the central UI: the cap is checked *before*
 * anything is created, so a tenant already at its limit is left untouched.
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
        {--driver=sqlite : Database driver (sqlite or mysql)}
        {--name= : Optional name for the new database}
        {--default : Make this the tenant default operational database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create an operational database for an existing tenant and migrate it';

    public function handle(AddOperationalDatabase $add): int
    {
        $tenantId = (string) $this->option('tenant');
        $driver = (string) $this->option('driver');
        $name = $this->option('name');
        $isDefault = (bool) $this->option('default');

        if ($tenantId === '') {
            $this->error('--tenant is required.');

            return self::INVALID;
        }

        $tenant = Tenant::query()->find($tenantId);

        if (! $tenant instanceof Tenant) {
            $this->error('Tenant ['.$tenantId.'] does not exist.');

            return self::FAILURE;
        }

        if (DatabaseDriver::tryFrom($driver) === null) {
            $this->error('Unsupported driver ['.$driver.']. Use sqlite or mysql.');

            return self::INVALID;
        }

        try {
            $database = $add->handle(
                $tenant,
                $driver,
                is_string($name) && $name !== '' ? $name : null,
                $isDefault,
            );
        } catch (PlanLimitExceededException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } catch (TenantException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Created data source ['.$database->id.'] '.$database->name.' ('.$database->driver->value.') — status: '.$database->status->value);

        if ($database->path !== null) {
            $this->line('Path: '.$database->path);
        }

        return self::SUCCESS;
    }
}
