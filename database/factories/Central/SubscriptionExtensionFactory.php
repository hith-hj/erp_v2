<?php

declare(strict_types=1);

namespace Database\Factories\Central;

use App\Enums\ExtensionKind;
use App\Models\Central\SubscriptionExtension;
use App\Models\Central\TenantSubscription;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionExtension>
 */
final class SubscriptionExtensionFactory extends Factory
{
    protected $model = SubscriptionExtension::class;

    public function definition(): array
    {
        return [
            'subscription_id' => TenantSubscription::factory(),
            // A feature grant is the most common extension and the one a
            // temporary promotion would use, so it is the default.
            'kind' => ExtensionKind::FEATURE,
            'feature_key' => 'reporting.export',
            'limit_key' => null,
            'limit_delta' => null,
            'extra_days' => 0,
            'starts_at' => now(),
            // Live until further notice, which is how a promotion is normally
            // issued; a dated window is opt-in via `expiresAt()`.
            'ends_at' => null,
            'reason' => null,
            'created_by' => null,
        ];
    }

    /**
     * An extension that stops applying at a given moment.
     */
    public function expiresAt(DateTimeInterface $endsAt): static
    {
        return $this->state(fn (): array => ['ends_at' => $endsAt]);
    }

    /**
     * An extension that does not take effect until a given moment.
     */
    public function startsAt(DateTimeInterface $startsAt): static
    {
        return $this->state(fn (): array => ['starts_at' => $startsAt]);
    }

    /**
     * A time extension that pushes the term out by whole days.
     */
    public function time(int $extraDays): static
    {
        return $this->state(fn (): array => [
            'kind' => ExtensionKind::TIME,
            'feature_key' => null,
            'limit_key' => null,
            'extra_days' => $extraDays,
        ]);
    }

    /**
     * An extension on an explicit subscription.
     */
    public function forSubscription(TenantSubscription $subscription): static
    {
        return $this->state(fn (): array => ['subscription_id' => $subscription->id]);
    }
}
