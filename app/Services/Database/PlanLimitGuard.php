<?php

declare(strict_types=1);

namespace App\Services\Database;

use App\Exceptions\PlanLimitExceededException;
use App\Exceptions\TenantException;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;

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
 */
final class PlanLimitGuard
{
    /**
     * Verify the tenant's plan can accommodate one more operational database.
     *
     * @param  float|null  $projectedSizeMb  size the new database is expected to
     *                                       occupy, added to current usage for
     *                                       the size check.
     *
     * @throws PlanLimitExceededException
     * @throws TenantException when no plan is assigned (fail closed)
     */
    public function assertCanProvision(Tenant $tenant, ?float $projectedSizeMb = null): void
    {
        $plan = $this->planFor($tenant);

        if ($plan->max_operational_databases !== null
            && $this->activeOperationalCount($tenant) >= $plan->max_operational_databases) {
            throw new PlanLimitExceededException(
                'Plan limit reached: maximum '.$plan->max_operational_databases
                .' operational databases allowed.'
            );
        }

        $this->assertSizeWithinLimit($plan, $this->totalOperationalSizeMb($tenant) + ($projectedSizeMb ?? 0.0));
    }

    /**
     * Re-check the size cap for databases the tenant is already using.
     *
     * @throws PlanLimitExceededException
     * @throws TenantException when no plan is assigned (fail closed)
     */
    public function assertUsageWithinLimits(Tenant $tenant): void
    {
        $this->assertSizeWithinLimit(
            $this->planFor($tenant),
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
     * The tenant's current plan, failing closed when none is assigned.
     */
    public function planFor(Tenant $tenant): Plan
    {
        // `plan` is a real column (the current plan's ULID) whose value shadows
        // the same-named belongsTo relation on attribute reads, so the related
        // Plan is resolved explicitly through the relation builder.
        $plan = $tenant->plan()->first();

        if ($plan === null) {
            throw new TenantException('No plan assigned to tenant ['.$tenant->id.']');
        }

        return $plan;
    }

    private function assertSizeWithinLimit(Plan $plan, float $usedMb): void
    {
        if ($plan->max_total_database_size_mb === null) {
            return;
        }

        if ($usedMb > $plan->max_total_database_size_mb) {
            throw new PlanLimitExceededException(
                'Plan limit reached: total operational database size ('
                .(round($usedMb, 2)).' MB) exceeds the maximum of '
                .$plan->max_total_database_size_mb.' MB.'
            );
        }
    }
}
