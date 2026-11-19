<?php

declare(strict_types=1);

namespace App\Services\Database;

use App\Domain\Plans\EffectivePlan;
use App\Enums\PlanLimit;
use App\Exceptions\PlanLimitExceededException;
use App\Exceptions\TenantException;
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
final class DatabaseLimitGuard
{
    public function __construct(
        private PlanResolver $resolver,
        private TenantConnectionManager $connections,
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
        $effective = $this->resolver->requireSubscription($tenant);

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

        $this->assertStorageWithinLimits($tenant, $effective, $projectedSizeMb ?? 0.0);
    }

    /**
     * Re-check the size cap for databases the tenant is already using.
     *
     * @throws PlanLimitExceededException
     * @throws TenantException when the tenant has no subscription (fail closed)
     */
    public function assertUsageWithinLimits(Tenant $tenant): void
    {
        $effective = $this->resolver->requireSubscription($tenant);
        $this->assertStorageWithinLimits($tenant, $effective);
    }

    /**
     * How many operational databases currently count against the plan.
     *
     * Active and archived databases count: a database abandoned mid-provisioning
     * must not permanently consume the tenant's allowance.
     */
    public function activeOperationalCount(Tenant $tenant): int
    {
        return $tenant->operationalDatabases()->whereIn('status', [\App\Enums\DatabaseStatus::ACTIVE, \App\Enums\DatabaseStatus::ARCHIVED, \App\Enums\DatabaseStatus::MIGRATING])->count();
    }

    /**
     * Combined recorded size (MB) of active and archived operational databases.
     */
    public function totalOperationalSizeMb(Tenant $tenant): float
    {
        return $tenant->operationalDatabases()->whereIn('status', [\App\Enums\DatabaseStatus::ACTIVE, \App\Enums\DatabaseStatus::ARCHIVED, \App\Enums\DatabaseStatus::MIGRATING])->sum('size_bytes') / 1_048_576;
    }

    private function assertStorageWithinLimits(Tenant $tenant, EffectivePlan $plan, float $projectedSizeMb = 0.0): void
    {
        $individualCap = $plan->limit(PlanLimit::MAX_DATABASE_SIZE_MB);
        $totalCap = $plan->limit(PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB);
        if ($individualCap === null && $totalCap === null) {
            return;
        }
        if ($individualCap !== null && $projectedSizeMb > $individualCap) {
            throw new PlanLimitExceededException('Plan limit reached: the new database exceeds the per-database maximum of '.$individualCap.' MB.');
        }

        $totalMb = $projectedSizeMb;
        foreach ($tenant->operationalDatabases()->whereIn('status', [\App\Enums\DatabaseStatus::ACTIVE, \App\Enums\DatabaseStatus::ARCHIVED, \App\Enums\DatabaseStatus::MIGRATING])->get() as $database) {
            $this->connections->refreshSize($database);
            $sizeMb = $database->size_bytes / 1_048_576;
            $totalMb += $sizeMb;
            if ($individualCap !== null && $sizeMb > $individualCap) {
                throw new PlanLimitExceededException('Plan limit reached: operational database "'.$database->name.'" exceeds the per-database maximum of '.$individualCap.' MB.');
            }
        }
        $this->assertSizeWithinLimit($totalCap, $totalMb);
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
