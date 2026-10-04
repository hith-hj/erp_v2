<?php

declare(strict_types=1);

namespace App\Actions\Tenants;

use App\DTO\CreateTenantDTO;
use App\Enums\TenantStatus;
use App\Exceptions\PlanException;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use App\Services\Database\TenantDatabaseFileManager;
use App\Services\Plans\SubscriptionManager;
use RuntimeException;

/**
 * Persist a new tenant's central record and its primary domain.
 *
 * Step 1 of provisioning, and nothing more: no databases are created here.
 * {@see ProvisionTenant} composes this with {@see TenantProvisioner}.
 *
 * The tenant is bound to a plan in the same step. That is deliberate: a tenant
 * with no subscription has no enforceable limits, so creating one unsubscribed
 * would create a row that fails closed on its very first database — better for
 * the binding to be part of coming into existence than to be a follow-up step
 * someone can forget.
 *
 * No per-tenant directory is created at this point. The directory is derived
 * from the tenant ULID and created by {@see TenantDatabaseFileManager} when the
 * first database file is written, so there is exactly one owner of that path.
 */
final class CreateTenant
{
    public function __construct(
        private SubscriptionManager $subscriptions,
    ) {}

    /**
     * @throws RuntimeException when the input fails validation, before any row
     *                          is written
     * @throws PlanException when the requested plan does not exist
     */
    public function handle(CreateTenantDTO $dto): Tenant
    {
        $errors = $dto->errors();

        if ($errors !== []) {
            throw new RuntimeException('Invalid tenant input: '.implode(', ', $errors));
        }

        $plan = $this->resolvePlan($dto->planId);

        $tenant = Tenant::create([
            'name' => $dto->tenantName,
            'status' => TenantStatus::PROVISIONING,
        ]);

        $tenant->domains()->create([
            'domain' => $dto->domain,
            'is_primary' => true,
        ]);

        // The binding: this row is the only record of which plan the tenant is
        // on, so it is created as part of the tenant coming into existence
        // rather than as a follow-up step.
        $this->subscriptions->assign($tenant, $plan);

        return $tenant;
    }

    /**
     * The plan to bind: the requested one, else the seeded system default.
     *
     * @throws PlanException when the named plan does not exist
     */
    private function resolvePlan(?string $planId): Plan
    {
        if ($planId === null) {
            $systemDefault = Plan::query()->systemDefault()->first();

            if ($systemDefault === null) {
                throw new PlanException(
                    'No plan assigned to tenant and no system-default plan exists.'
                );
            }

            return $systemDefault;
        }

        return Plan::query()->find($planId)
            ?? throw new PlanException('Plan ['.$planId.'] does not exist.');
    }
}
