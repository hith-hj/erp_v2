<?php

declare(strict_types=1);

namespace App\Actions\Databases;

use App\Enums\DatabaseStatus;
use App\Exceptions\TenantException;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Services\Database\OperationalDatabaseManager;
use Illuminate\Support\Str;

/**
 * Create an operational `tenant_databases` registry row (Step 9.2).
 *
 * Plan count limits are enforced *before* the row is created (fail closed):
 * when the tenant has already reached `max_operational_databases` no row is
 * written. The row starts in `provisioning` status with `size_bytes = 0` and
 * `is_default = false`.
 *
 * Migrations/seeding/SQLite-file creation are handled by
 * ProvisionOperationalDatabase / ProvisionDataSource — this action only owns
 * the registry row + plan-limit gate.
 */
final class CreateTenantDatabase
{
    public function __construct(
        private OperationalDatabaseManager $operationalManager,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  extra registry columns (name, driver, …)
     */
    public function handle(Tenant $tenant, array $attributes = []): TenantDatabase
    {
        $this->operationalManager->checkPlanLimits($tenant);

        $attributes = array_merge([
            'name' => 'operational-'.Str::ulid(),
            'type' => 'operational',
            'status' => DatabaseStatus::PROVISIONING,
            'is_default' => false,
            'size_bytes' => 0,
        ], $attributes);

        $database = $tenant->databases()->create($attributes);

        if (! $database->exists) {
            throw new TenantException('Unable to create tenant database record.');
        }

        return $database->refresh();
    }
}
