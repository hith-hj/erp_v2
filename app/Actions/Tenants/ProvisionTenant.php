<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\DTO\CreateTenantDTO;
use App\Models\Central\Tenant;
use App\Services\Database\TenantProvisioner;

/**
 * The complete "create a tenant" use case: persist the central record, then
 * run the full provisioning pipeline.
 *
 * Callers (the central UI, `tenant:create`) depend on this one class, so a
 * tenant provisioned from the CLI is indistinguishable from one provisioned
 * from the browser.
 *
 * @throws \App\Exceptions\TenantException
 */
final class ProvisionTenant
{
    public function __construct(
        private CreateTenant $createTenant,
        private TenantProvisioner $provisioner,
    ) {}

    /**
     * @return Tenant the tenant in its final `active` state
     */
    public function handle(CreateTenantDTO $dto): Tenant
    {
        $tenant = $this->createTenant->handle($dto);

        $this->provisioner->provision($tenant, $dto);

        return $tenant->fresh();
    }
}
