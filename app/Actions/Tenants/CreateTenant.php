<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\DTO\CreateTenantDTO;
use App\Enums\TenantStatus;
use App\Models\Central\Tenant;
use App\Services\Database\TenantDatabaseFileManager;
use RuntimeException;

/**
 * Persist a new tenant's central record and its primary domain.
 *
 * Step 1 of provisioning, and nothing more: no databases are created here.
 * {@see ProvisionTenant} composes this with {@see TenantProvisioner}.
 *
 * No per-tenant directory is created at this point. The directory is derived
 * from the tenant ULID and created by {@see TenantDatabaseFileManager} when the
 * first database file is written, so there is exactly one owner of that path.
 */
final class CreateTenant
{
    /**
     * @throws RuntimeException when the input fails validation, before any row
     *                          is written
     */
    public function handle(CreateTenantDTO $dto): Tenant
    {
        $errors = $dto->errors();

        if ($errors !== []) {
            throw new RuntimeException('Invalid tenant input: '.implode(', ', $errors));
        }

        $tenant = Tenant::create([
            'name' => $dto->tenantName,
            'status' => TenantStatus::PROVISIONING,
            'plan' => $dto->planId,
        ]);

        $tenant->domains()->create([
            'domain' => $dto->domain,
            'is_primary' => true,
        ]);

        return $tenant;
    }
}
