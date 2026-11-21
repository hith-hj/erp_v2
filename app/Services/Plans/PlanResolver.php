<?php

declare(strict_types=1);

namespace App\Services\Plans;

use App\Domain\Plans\EffectivePlan;
use App\Enums\ExtensionKind;
use App\Enums\PlanLimit;
use App\Exceptions\TenantException;
use App\Models\Central\Plan;
use App\Models\Central\SubscriptionExtension;
use App\Models\Central\Tenant;
use App\Models\Central\TenantSubscription;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Turns a tenant into the {@see EffectivePlan} it is currently entitled to.
 *
 * Four layers are folded together, each able to override the one above it:
 *
 *   1. **the template and its ancestors** — {@see Plan::limit()} already walks
 *      `parent_id`, so a regional variant inherits silently.
 *   2. **the subscription's overrides** — a limit or feature key the
 *      subscription mentions replaces the template's value; a key it stays
 *      silent about is inherited.
 *   3. **the extensions in force right now** — additive for limits (a `delta`)
 *      and granting for features, bounded by their own start/end window.
 *   4. **the term** — `ends_at` (already widened by any live time extension) and
 *      `grace_ends_at` decide whether writes are permitted at all.
 *
 * ## Why this is memoised per request, not cached
 *
 * A resolved plan cannot change halfway through a request, so the result is
 * memoised for the life of this instance (which Laravel shares for the request)
 * rather than written to a shared cache. A cache would need invalidation from
 * every write path — plan edits, overrides, extensions, subscription changes —
 * and a missed invalidation would hand a tenant the wrong limits for as long as
 * the TTL lasted. Re-resolving once per request is the safer failure than that.
 */
final class PlanResolver
{
    /**
     * Resolved plans, keyed by tenant id.
     *
     * @var array<string, EffectivePlan>
     */
    private array $resolved = [];

    /**
     * The tenant's effective plan, or {@see EffectivePlan::none()} when it has
     * no subscription.
     */
    public function resolve(Tenant $tenant, ?CarbonInterface $at = null): EffectivePlan
    {
        // An explicit "as of" is a question about the past or the future, so it
        // is never served from the memo. Only the default (now) is cached.
        if ($at !== null) {
            return $this->build($tenant, $at);
        }

        return $this->resolved[$tenant->id] ??= $this->build($tenant, Carbon::now());
    }

    public function requireSubscription(Tenant $tenant): EffectivePlan
    {
        $effective = $this->resolve($tenant);
        if (! $effective->isSubscribed()) {
            throw new TenantException('No plan assigned to tenant ['.$tenant->id.']');
        }

        return $effective;
    }

    /** Template inheritance and registry defaults, before tenant adjustments.
     * @return array<string, int|float>
     */
    public function templateLimits(Plan $plan): array
    {
        $limits = [];
        foreach (PlanLimit::cases() as $limit) {
            $value = $plan->limit($limit) ?? $limit->defaultValue();
            if ($value !== null) {
                $limits[$limit->value] = $value;
            }
        }

        return $limits;
    }

    /**
     * Drop a tenant's memoised plan.
     *
     * Called by {@see SubscriptionManager} on every write, so a caller that
     * changes a plan mid-request sees the change immediately.
     */
    public function forget(Tenant|string $tenant): void
    {
        unset($this->resolved[$tenant instanceof Tenant ? $tenant->id : $tenant]);
    }

    /**
     * Drop every memoised plan.
     *
     * For a change that cannot be attributed to one tenant: editing a template
     * reprices every tenant bound to it *and* every tenant bound to one of its
     * descendants, and narrowing that set is far likelier to be wrong than
     * flushing it is to be expensive.
     */
    public function flush(): void
    {
        $this->resolved = [];
    }

    private function build(Tenant $tenant, CarbonInterface $now): EffectivePlan
    {
        $subscription = $tenant->currentSubscription();

        if ($subscription === null) {
            return EffectivePlan::none();
        }

        $plan = $subscription->plan;

        if ($plan === null) {
            // Bound to a plan that no longer exists. Treated as unsubscribed
            // rather than as unlimited.
            return EffectivePlan::none();
        }

        return new EffectivePlan(
            plan: $plan,
            subscription: $subscription,
            limits: $this->resolveLimits($plan, $subscription, $now),
            features: $this->resolveFeatures($plan, $subscription, $now),
            expiresAt: $subscription->effectiveEnd($now),
            graceEndsAt: $subscription->grace_ends_at,
            // Both must hold: the status says the row still binds, and the
            // dates say the term has not lapsed. Either alone is insufficient,
            // because either can be stale relative to the other.
            allowsWrite: $subscription->allowsWrite() && ! $this->hasLapsed($subscription, $now),
        );
    }

    /**
     * @return array<string, int|float>
     */
    private function resolveLimits(
        Plan $plan,
        TenantSubscription $subscription,
        CarbonInterface $now,
    ): array {
        $limits = $this->templateLimits($plan);

        // 2. The tenant's negotiated departures. Replaces, never adds: an
        // override says what this customer gets, not what they get on top.
        foreach ($subscription->overrides_json ?? [] as $key => $value) {
            $limits[$key] = PlanLimit::coerceNumber($value);
        }

        // 3. Live limit extensions, which are additive by definition — "three
        // more this month" is a delta, not a replacement.
        foreach ($this->activeExtensions($subscription, ExtensionKind::LIMIT, $now) as $extension) {
            $key = (string) $extension->limit_key;

            $limits[$key] = ($limits[$key] ?? 0) + (int) $extension->limit_delta;
        }

        return $limits;
    }

    /**
     * @return array<string, bool>
     */
    private function resolveFeatures(
        Plan $plan,
        TenantSubscription $subscription,
        CarbonInterface $now,
    ): array {
        $features = [];

        // 1. Everything the template grants, following inheritance.
        foreach ($plan->grantsAll() as $key => $granted) {
            $features[$key] = $granted;
        }

        // 2. Explicit opt-outs and opt-ins recorded on the subscription.
        foreach ($subscription->feature_overrides_json ?? [] as $key => $enabled) {
            $features[$key] = is_array($enabled) ? (bool) ($enabled['enabled'] ?? false) : (bool) $enabled;
        }

        // 3. Live grants, except where an operator explicitly revoked an app.
        foreach ($this->activeExtensions($subscription, ExtensionKind::FEATURE, $now) as $extension) {
            $key = (string) $extension->feature_key;
            if (in_array($key, \App\Enums\AppChannel::featureKeys(), true)
                && array_key_exists($key, $subscription->feature_overrides_json ?? [])
                && $features[$key] === false) {
                continue;
            }
            $features[$key] = true;
        }

        return array_intersect_key($features, FeatureRegistry::definitions());
    }

    /**
     * Extensions of one kind that are in force at the given moment.
     *
     * @return \Illuminate\Support\Collection<int, SubscriptionExtension>
     */
    private function activeExtensions(
        TenantSubscription $subscription,
        ExtensionKind $kind,
        CarbonInterface $now,
    ) {
        return $subscription->extensions()
            ->ofKind($kind)
            ->activeAt($now)
            ->whereNotNull(
                $kind === ExtensionKind::LIMIT ? 'limit_key' : 'feature_key'
            )
            ->get();
    }

    /**
     * Whether the term has run out, treating grace as still-live.
     *
     * Grace deliberately keeps a lapsed tenant writable until the window itself
     * closes; {@see EffectivePlan::isInGrace()} separately reports that this is
     * what is happening.
     */
    private function hasLapsed(TenantSubscription $subscription, CarbonInterface $now): bool
    {
        if ($subscription->grace_ends_at !== null && $subscription->grace_ends_at->isFuture($now)) {
            return false;
        }

        $end = $subscription->effectiveEnd($now);

        return $end !== null && $end->isPast($now);
    }
}
