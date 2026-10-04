<?php

declare(strict_types=1);

namespace App\Services\Database;

use App\Domain\Plans\EffectivePlan;
use App\Enums\PlanLimit;
use App\Exceptions\PlanLimitExceededException;
use App\Exceptions\TenantException;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use App\Services\Plans\PlanResolver;

/**
 * The single authority on "may this tenant do that with its databases?".
 *
 * These checks were spread across OperationalDatabaseManager and then invoked
 * from five different call sites, each re-implementing slightly different
 * wording and slightly different rules. They are now defined once, with the
 * two genuinely different rules named for what they are:
 *
 *  - {@see assertCanProvision()}    — creation time. Both the count cap and the
 *    size cap apply, because nothing has been created yet (fail closed).
 *  - {@see assertUsageWithinLimits()} — runtime, for databases that already
 *    exist. Only the size cap applies: re-applying the count cap would reject
 *    a tenant that is legitimately *at* its cap.
 *
 * Every limit comes from {@see PlanResolver}, so a per-tenant override, a live
 * extension and the subscription term are all honoured here. Reading the plan
 * template directly would silently ignore all three.
 */
final class PlanLimitGuard
{
    public function __construct(
        private PlanResolver $resolver,
    ) {}

    /**
     * Verify the tenant's plan can accommodate one more operational database.
     *
     * @param  float|null  $projectedSizeMb  size the new database is expected to
     *                                       occupy, added to current usage for
     *                                       the size check.
     *
     * @throws PlanLimitExceededException
     * @throws TenantException when the tenant has no subscription (fail closed)
     */
    public function assertCanProvision(Tenant $tenant, ?float $projectedSizeMb = null): void
    {
        $effective = $this->effectivePlanFor($tenant);

        // An expired tenant is read-only before any limit is even consulted: a
        // tenant whose term lapsed gets no cap reached, it simply cannot write.
        if (! $effective->allowsWrite()) {
            throw new PlanLimitExceededException(
                'Subscription '.$this->expiryReason($effective)
                .': the tenant cannot provision anything new.'
            );
        }

        $countCap = $effective->limit(PlanLimit::MAX_OPERATIONAL_DATABASES);

        if ($countCap !== null
            && $this->activeOperationalCount($tenant) >= $countCap) {
            throw new PlanLimitExceededException(
                'Plan limit reached: maximum '.$countCap
                .' operational databases allowed.'
            );
        }

        $this->assertSizeWithinLimit(
            $effective->limit(PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB),
            $this->totalOperationalSizeMb($tenant) + ($projectedSizeMb ?? 0.0),
        );
    }

    /**
     * Re-check the size cap for databases the tenant is already using.
     *
     * @throws PlanLimitExceededException
     * @throws TenantException when the tenant has no subscription (fail closed)
     */
    public function assertUsageWithinLimits(Tenant $tenant): void
    {
        $this->assertSizeWithinLimit(
            $this->effectivePlanFor($tenant)->limit(PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB),
            $this->totalOperationalSizeMb($tenant),
        );
    }

    /**
     * How many operational databases currently count against the plan.
     *
     * Only `active` databases count: a database abandoned mid-provisioning
     * must not permanently consume the tenant's allowance.
     */
    public function activeOperationalCount(Tenant $tenant): int
    {
        return $tenant->activeOperationalDatabases()->count();
    }

    /**
     * Combined recorded size (MB) of the tenant's active operational databases.
     */
    public function totalOperationalSizeMb(Tenant $tenant): float
    {
        return $tenant->activeOperationalDatabases()->sum('size_bytes') / 1_048_576;
    }

    /**
     * The tenant's current plan template, failing closed when it has none.
     *
     * Kept for callers that genuinely need the template itself. Enforcement
     * should use {@see effectivePlanFor()}, which folds in the per-tenant
     * overrides and extensions a template alone does not know about.
     *
     * @throws TenantException when the tenant has no subscription
     */
    public function planFor(Tenant $tenant): Plan
    {
        $plan = $tenant->currentPlan();

        if ($plan === null) {
            throw new TenantException('No plan assigned to tenant ['.$tenant->id.']');
        }

        return $plan;
    }

    /**
     * The tenant's fully resolved entitlements: template, overrides, live
     * extensions and term in one value.
     *
     * @throws TenantException when the tenant has no subscription (fail closed)
     */
    public function effectivePlanFor(Tenant $tenant): EffectivePlan
    {
        $effective = $this->resolver->resolve($tenant);

        // Unsubscribed is a distinct failure from "at the cap": the first means
        // there is nothing to enforce against, the second means there is.
        if (! $effective->isSubscribed()) {
            throw new TenantException('No plan assigned to tenant ['.$tenant->id.']');
        }

        return $effective;
    }

    /**
     * Whether a tenant is entitled to a feature.
     *
     * @throws TenantException when the tenant has no subscription (fail closed)
     */
    public function grantsFeature(Tenant $tenant, string $featureKey): bool
    {
        return $this->effectivePlanFor($tenant)->grants($featureKey);
    }

    /**
     * A short phrase explaining why the tenant cannot write, for the message.
     */
    private function expiryReason(EffectivePlan $effective): string
    {
        if ($effective->isInGrace()) {
            return 'in its grace period';
        }

        if ($effective->isExpired()) {
            return 'expired on '.($effective->expiresAt()?->toDateString() ?? 'an unknown date');
        }

        return 'is not active';
    }

    private function assertSizeWithinLimit(int|float|null $sizeCap, float $usedMb): void
    {
        if ($sizeCap === null) {
            return;
        }

        if ($usedMb > $sizeCap) {
            throw new PlanLimitExceededException(
                'Plan limit reached: total operational database size ('
                .(round($usedMb, 2)).' MB) exceeds the maximum of '
                .$sizeCap.' MB.'
            );
        }
    }
}
