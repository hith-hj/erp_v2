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
use Carbon\CarbonImmutable;
use RuntimeException;
use Throwable;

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
            'operational_database_driver' => $dto->operationalDriver,
            'status' => TenantStatus::PROVISIONING,
        ]);

        $tenant->domains()->create([
            'domain' => $dto->domain,
            'is_primary' => true,
        ]);

        // The binding: this row is the only record of which plan the tenant is
        // on, so it is created as part of the tenant coming into existence
        // rather than as a follow-up step. The term and any negotiated
        // overrides ride along, so selling a tenant a dated plan and a custom
        // cap is one operation rather than a create followed by an edit.
        $this->subscriptions->assign(
            $tenant,
            $plan,
            startsAt: $this->date($dto->planStartsAt),
            endsAt: $this->date($dto->planEndsAt),
            overrides: $dto->planOverrides,
            featureOverrides: $dto->planFeatureOverrides,
        );

        return $tenant;
    }

    /**
     * A `Y-m-d` string from the DTO as an immutable date, or null for "now" /
     * "perpetual".
     *
     * @throws RuntimeException on an unparseable date, before any row is written
     */
    private function date(?string $value): ?CarbonImmutable
    {
        if ($value === null || mb_trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::createFromFormat('Y-m-d', $value)
                ?? throw new RuntimeException('Invalid date ['.$value.']. Expected YYYY-MM-DD.');
        } catch (Throwable $e) {
            throw new RuntimeException(
                'Invalid date ['.$value.'] for the plan term. Expected YYYY-MM-DD.',
                0,
                $e,
            );
        }
    }

    /**
     * The plan to bind: the requested one, else the seeded system default.
     *
     * A retired plan is refused here even though the subscription screen still
     * offers one: that screen has to keep showing the plan a tenant is already
     * bound to, whereas *choosing* one for a brand-new tenant means a contract
     * starting today, which is exactly what retiring a template forbids.
     *
     * @throws PlanException when the named plan does not exist, or is retired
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

        $plan = Plan::query()->find($planId)
            ?? throw new PlanException('Plan ['.$planId.'] does not exist.');

        if (! $plan->is_active) {
            throw new PlanException(
                'Plan ['.$plan->name.'] is retired and cannot be assigned to a new tenant.'
            );
        }

        return $plan;
    }
}
