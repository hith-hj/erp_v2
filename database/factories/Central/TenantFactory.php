<?php

declare(strict_types=1);

namespace Database\Factories\Central;

use App\Enums\TenantStatus;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use App\Services\Plans\SubscriptionManager;
use Illuminate\Database\Eloquent\Factories\Factory;

final class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'status' => TenantStatus::PROVISIONING,
        ];
    }

    /**
     * A tenant bound to a plan through a subscription.
     *
     * Most tests need a tenant that can actually provision, and a tenant with no
     * subscription fails closed. Binding in a callback — rather than as a
     * column — keeps the tenant row itself plan-free.
     *
     * @param  Plan|string|callable():Plan|null  $plan  null builds a fresh plan
     */
    public function subscribed(Plan|string|callable|null $plan = null): static
    {
        return $this->afterCreating(function (Tenant $tenant) use ($plan): void {
            app(SubscriptionManager::class)->assign(
                $tenant,
                match (true) {
                    is_callable($plan) => $plan(),
                    $plan instanceof Plan => $plan,
                    is_string($plan) => Plan::query()->findOrFail($plan),
                    default => Plan::factory()->create(),
                },
            );
        });
    }

    /**
     * A tenant with no subscription at all.
     *
     * Explicit because "unsubscribed" is a state worth testing — it must fail
     * closed — and silently getting a plan here would invert the test.
     */
    public function unsubscribed(): static
    {
        return $this->state(fn (): array => []);
    }

    public function active(): static
    {
        return $this->state(fn (): array => [
            'status' => TenantStatus::ACTIVE,
        ]);
    }
}
