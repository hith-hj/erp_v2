<?php

declare(strict_types=1);

namespace Database\Factories\Central;

use App\Enums\SubscriptionStatus;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use App\Models\Central\TenantSubscription;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TenantSubscription>
 */
final class TenantSubscriptionFactory extends Factory
{
    protected $model = TenantSubscription::class;

    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'plan_id' => Plan::factory(),
            'starts_at' => now(),
            // Perpetual by default: the overwhelming majority of subscriptions
            // have no end date, and a surprising fake expiry would make tests
            // assert the wrong thing.
            'ends_at' => null,
            'grace_ends_at' => null,
            'status' => SubscriptionStatus::ACTIVE,
            'overrides_json' => [],
            'feature_overrides_json' => [],
        ];
    }

    /**
     * A subscription that ended `days` ago, out of grace.
     */
    public function expired(int $days = 1): static
    {
        return $this->state(fn (): array => [
            'starts_at' => now()->subDays($days + 30),
            'ends_at' => now()->subDays($days),
            'grace_ends_at' => now()->subDays($days - 1),
            'status' => SubscriptionStatus::EXPIRED,
        ]);
    }

    /**
     * A subscription past its end date but inside its grace window.
     */
    public function inGrace(int $graceDays = 7): static
    {
        return $this->state(fn (): array => [
            'starts_at' => now()->subDays(30),
            'ends_at' => now()->subDay(),
            'grace_ends_at' => now()->addDays($graceDays),
            'status' => SubscriptionStatus::GRACE,
        ]);
    }

    /**
     * A subscription that departs from its template on the given limits.
     *
     * @param  array<string, int|float>  $overrides
     */
    public function overriding(array $overrides): static
    {
        return $this->state(fn (): array => ['overrides_json' => $overrides]);
    }

    /**
     * A subscription for a specific tenant.
     */
    public function forTenant(Tenant $tenant): static
    {
        return $this->state(fn (): array => ['tenant_id' => $tenant->id]);
    }

    /**
     * A subscription on a specific plan.
     */
    public function onPlan(Plan $plan): static
    {
        return $this->state(fn (): array => ['plan_id' => $plan->id]);
    }

    /**
     * A subscription that opts in or out of specific features.
     *
     * @param  array<string, bool>  $features
     */
    public function withFeatures(array $features): static
    {
        return $this->state(fn (): array => ['feature_overrides_json' => $features]);
    }
}
