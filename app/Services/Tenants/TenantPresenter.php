<?php

declare(strict_types=1);

namespace App\Services\Tenants;

use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Enums\PlanLimit;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use Illuminate\Support\Collection;

/**
 * Builds the read model behind the central tenant screen (Spec §13, §35).
 *
 * The important part is {@see overview()}: the effective ceilings a tenant is
 * held to are *resolved from its subscription*, not read off the template. A
 * per-tenant override wins over the template, so a view that reads the
 * template's limits directly would under-report what the tenant is actually
 * allowed — which reads as a bug on the one screen an operator uses to answer
 * "why was this refused?".
 */
final class TenantPresenter
{
    /**
     * Everything the tenant detail screen needs.
     *
     * @return array<string, mixed>
     */
    public function overview(Tenant $tenant): array
    {
        $subscription = $tenant->currentSubscription();

        $plan = $subscription?->plan;

        $operationalDatabases = $this->operationalDatabases($tenant);

        return [
            'tenant' => $tenant,
            'subscription' => $subscription,
            'plan' => $plan,
            'maxOperationalDatabases' => $subscription?->effectiveLimits()[PlanLimit::MAX_OPERATIONAL_DATABASES->value]
                ?? $plan?->limit(PlanLimit::MAX_OPERATIONAL_DATABASES),
            'maxTotalSizeMb' => $subscription?->effectiveLimits()[PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value]
                ?? $plan?->limit(PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB),
            'domains' => $tenant->domains()->orderByDesc('is_primary')->get(),
            'databases' => $tenant->databases()->orderBy('type')->orderBy('name')->get(),
            // Central visibility of plan usage (Spec §35).
            'usedDatabaseCount' => $operationalDatabases->count(),
            'usedSizeBytes' => (int) $operationalDatabases->sum('size_bytes'),
        ];
    }

    /**
     * The tenant's active operational databases — the ones that count against
     * its plan.
     *
     * @return Collection<int, TenantDatabase>
     */
    public function operationalDatabases(Tenant $tenant): Collection
    {
        return $tenant->databases()
            ->where('type', DatabaseType::OPERATIONAL)
            ->where('status', DatabaseStatus::ACTIVE)
            ->get();
    }

    /**
     * The plans a new tenant may be offered on the create form.
     *
     * @return Collection<int, Plan>
     */
    public function assignablePlans(): Collection
    {
        return Plan::query()->assignable()->orderBy('name')->get();
    }
}
