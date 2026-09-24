<?php

declare(strict_types=1);

namespace App\Actions\Databases;

use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Services\Database\OperationalDatabaseManager;
use Illuminate\Support\Facades\DB;

/**
 * Add an operational database to an existing tenant (Step 11.3 / Step 13.4).
 *
 * Entry point for callers that are *not* provisioning a whole tenant and thus
 * have no {@see \App\DTO\CreateTenantDTO} — central database management and the
 * `tenant:database:add` command.
 *
 * The plan count/size cap is enforced *before* anything is created (fail
 * closed, Spec §35). When `$isDefault` is requested the tenant's previous
 * default operational database is demoted first, keeping the
 * "at most one default per tenant" invariant that
 * {@see \App\Http\Middleware\EnsureDataSourceAccess::resolveFor()} relies on.
 */
final class AddOperationalDatabase
{
    public function __construct(
        private OperationalDatabaseManager $manager,
        private ProvisionOperationalDatabase $provisioner,
    ) {}

    public function handle(
        Tenant $tenant,
        string $driver = 'sqlite',
        ?string $name = null,
        bool $isDefault = false,
    ): TenantDatabase {
        return DB::connection('central')->transaction(function () use ($tenant, $driver, $name, $isDefault): TenantDatabase {
            $lockedTenant = Tenant::query()
                ->whereKey($tenant->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->manager->checkPlanLimits($lockedTenant);

            if ($isDefault) {
                $lockedTenant->activeOperationalDatabases()
                    ->where('is_default', true)
                    ->update(['is_default' => false]);
            }

            return $this->provisioner->forDriver($lockedTenant, $driver, $isDefault, $name);
        });
    }
}
