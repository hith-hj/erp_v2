<?php

declare(strict_types=1);

namespace App\Services\Plans;

use App\Enums\ExtensionKind;
use App\Enums\PlanLimit;
use App\Enums\SubscriptionStatus;
use App\Exceptions\PlanException;
use App\Models\Central\Plan;
use App\Models\Central\SubscriptionExtension;
use App\Models\Central\Tenant;
use App\Models\Central\TenantSubscription;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The single writer of a tenant's subscription state.
 *
 * Every path that binds, rebinds, extends or ends a subscription goes through
 * here, so the one invariant that matters is enforced in exactly one place
 * rather than being re-implemented per call site:
 *
 *  - **A tenant has at most one binding subscription.** Assigning supersedes
 *    the previous one instead of adding a second row, so
 *    {@see Tenant::currentSubscription()} is unambiguous.
 *
 * Every write also forgets the tenant's memoised {@see EffectivePlan}, so a
 * caller that changes a plan mid-request sees the change immediately rather than
 * a stale resolution. That call is kept even though `TenantSubscription`'s and
 * `SubscriptionExtension`'s own `saved` / `deleted` hooks now do the same thing:
 * the hooks make the invariant a property of the row (so a direct write cannot
 * bypass it), and this makes the manager's intent legible without having to go
 * and read them.
 */
final class SubscriptionManager
{
    public function __construct(
        private PlanResolver $resolver,
    ) {}

    /**
     * Bind a tenant to a plan, superseding whatever it was bound to.
     *
     * @param  CarbonInterface|null  $startsAt  defaults to now
     * @param  CarbonInterface|null  $endsAt  null = perpetual
     * @param  array<string, int|float>  $overrides  per-tenant limit overrides
     * @param  array<string, bool>  $featureOverrides
     */
    public function assign(
        Tenant $tenant,
        Plan $plan,
        ?CarbonInterface $startsAt = null,
        ?CarbonInterface $endsAt = null,
        array $overrides = [],
        array $featureOverrides = [],
    ): TenantSubscription {
        // Rejected before the transaction opens: an unknown key in a limits blob
        // would otherwise override a limit that nothing checks, silently.
        PlanLimit::assertKnownKeys($overrides);
        FeatureRegistry::assertKnownKeys($featureOverrides);

        return DB::connection('central')->transaction(function () use (
            $tenant,
            $plan,
            $startsAt,
            $endsAt,
            $overrides,
            $featureOverrides
        ): TenantSubscription {
            $previous = $tenant->currentSubscription();

            // Lock the tenant so two concurrent assignments cannot both read the
            // same "current" subscription and each supersede it — which would
            // leave two rows claiming to bind.
            $locked = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();

            $subscription = new TenantSubscription([
                'tenant_id' => $locked->id,
                'plan_id' => $plan->id,
                'supersedes_id' => $previous?->id,
                'starts_at' => $startsAt ?? now(),
                'ends_at' => $endsAt,
                'grace_ends_at' => null,
                'status' => SubscriptionStatus::ACTIVE,
                'overrides_json' => $overrides,
                'feature_overrides_json' => $featureOverrides,
            ]);

            $subscription->save();

            $previous?->update(['status' => SubscriptionStatus::SUPERSEDED]);

            $this->resolver->forget($locked);

            return $subscription;
        });
    }

    /**
     * Move a tenant to a different plan, keeping its overrides.
     *
     * The overrides travel with the tenant because they express what was
     * individually negotiated about *this* customer, not about the plan.
     */
    public function changePlan(Tenant $tenant, Plan $plan): TenantSubscription
    {
        $current = $tenant->currentSubscription();

        return $this->assign(
            $tenant,
            $plan,
            $current?->starts_at,
            // A plan change is not a renewal: the existing end date is kept so
            // moving plans cannot silently extend a paid term.
            $current?->ends_at,
            $current?->overrides_json ?? [],
            $current?->feature_overrides_json ?? [],
        );
    }

    /**
     * End a subscription by choice rather than by time.
     *
     * The row is kept: it is the tenant's billing history.
     */
    public function cancel(Tenant $tenant, ?CarbonInterface $endsAt = null): TenantSubscription
    {
        $current = $this->requireCurrent($tenant);

        $current->update([
            'status' => SubscriptionStatus::CANCELLED,
            'ends_at' => $endsAt ?? $current->ends_at,
        ]);

        $this->resolver->forget($tenant);

        return $current->fresh();
    }

    /**
     * Add a time extension to the live subscription.
     *
     * An open-ended extension makes the term perpetual; pass `endsAt` to bound
     * the extra time instead.
     *
     * @throws PlanException when the tenant has no binding subscription
     */
    public function extendTime(
        Tenant $tenant,
        int $extraDays,
        ?CarbonInterface $endsAt = null,
        ?string $reason = null,
    ): SubscriptionExtension {
        return $this->extend(
            $tenant,
            ExtensionKind::TIME,
            extraDays: $extraDays,
            endsAt: $endsAt,
            reason: $reason,
        );
    }

    /**
     * Grant a feature on top of the live subscription, without rebinding the
     * tenant to a plan that carries it.
     *
     * @throws PlanException when the tenant has no binding subscription
     */
    public function extendFeature(
        Tenant $tenant,
        string $featureKey,
        ?CarbonInterface $endsAt = null,
        ?string $reason = null,
    ): SubscriptionExtension {
        if (! FeatureRegistry::has($featureKey)) {
            throw new InvalidArgumentException('Unknown feature key: '.$featureKey);
        }

        return $this->extend(
            $tenant,
            ExtensionKind::FEATURE,
            featureKey: $featureKey,
            endsAt: $endsAt,
            reason: $reason,
        );
    }

    /**
     * Record a one-off adjustment to a single limit.
     *
     * @throws PlanException when the tenant has no binding subscription, or the
     *                       limit key is unknown
     */
    public function extendLimit(
        Tenant $tenant,
        string $limitKey,
        int $delta,
        ?CarbonInterface $endsAt = null,
        ?string $reason = null,
    ): SubscriptionExtension {
        PlanLimit::parseKey($limitKey);

        return $this->extend(
            $tenant,
            ExtensionKind::LIMIT,
            limitKey: $limitKey,
            limitDelta: $delta,
            endsAt: $endsAt,
            reason: $reason,
        );
    }

    /**
     * The tenant's binding subscription.
     *
     * @throws PlanException when there is none — a tenant with no subscription
     *                       is a real state, not an empty result to shrug at
     */
    public function requireCurrent(Tenant $tenant): TenantSubscription
    {
        $current = $tenant->currentSubscription();

        if ($current === null) {
            throw new PlanException(
                'Tenant ['.$tenant->id.'] has no active subscription to extend.'
            );
        }

        return $current;
    }

    /**
     * @throws PlanException when the tenant has no binding subscription
     */
    private function extend(
        Tenant $tenant,
        ExtensionKind $kind,
        ?string $featureKey = null,
        ?string $limitKey = null,
        ?int $limitDelta = null,
        int $extraDays = 0,
        ?CarbonInterface $endsAt = null,
        ?string $reason = null,
    ): SubscriptionExtension {
        $current = $this->requireCurrent($tenant);

        $extension = new SubscriptionExtension([
            'subscription_id' => $current->id,
            'kind' => $kind,
            'feature_key' => $featureKey,
            'limit_key' => $limitKey,
            'limit_delta' => $limitDelta,
            'extra_days' => $extraDays,
            'starts_at' => now(),
            'ends_at' => $endsAt,
            'reason' => $reason,
        ]);

        $extension->save();

        $this->resolver->forget($tenant);

        return $extension;
    }
}
