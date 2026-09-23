<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\DTO\CreateTenantDTO;
use App\Models\Central\Tenant;
use App\Services\Database\DatabaseProvisioner;

final class ProvisionTenant
{
    public function __construct(
        private CreateTenant $createTenant,
        private DatabaseProvisioner $provisioner,
    ) {}

    /**
     * Create a tenant central record and run the full provisioning pipeline.
     *
     * The returned tenant is in the ACTIVE state and ready for use.
     *
     * @throws \App\Exceptions\TenantException
     */
    public function handle(CreateTenantDTO $dto): Tenant
    {
        $tenant = $this->createTenant->handle($dto);

        $this->provisioner->provision($tenant, $dto);

        return $tenant->fresh();
    }
}
