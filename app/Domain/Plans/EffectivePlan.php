<?php

declare(strict_types=1);

namespace App\Domain\Plans;

use App\Enums\PlanLimit;
use App\Models\Central\Plan;
use App\Models\Central\TenantSubscription;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Everything one tenant is currently entitled to, resolved into one immutable
 * value.
 *
 * Built by {@see \App\Services\Plans\PlanResolver} from four layers, each
 * narrowing or widening the one above it:
 *
 *   1. the plan template and its ancestors' declared limits and features,
 *   2. the subscription's per-tenant overrides,
 *   3. the extensions in force right now,
 *   4. the term itself, clamped by `ends_at` / `grace_ends_at`.
 *
 * Immutable on purpose: once resolved, a caller cannot be surprised by the
 * value changing underneath it mid-request, and the same object can be passed
 * around without defensive copies.
 *
 * A limit or feature that is absent means *unbounded / not granted*, never
 * zero. That distinction is the whole point of the layering — a template that
 * says nothing about a limit must not read as "this tenant may have none".
 */
final readonly class EffectivePlan
{
    /**
     * @param  array<string, int|float>  $limits
     * @param  array<string, bool>  $features
     */
    public function __construct(
        private ?Plan $plan,
        private ?TenantSubscription $subscription,
        private array $limits,
        private array $features,
        private ?CarbonInterface $expiresAt,
        private ?CarbonInterface $graceEndsAt,
        private bool $allowsWrite,
    ) {}

    /**
     * The resolved state of a tenant with no subscription at all.
     *
     * Everything is denied rather than throwing, so a caller can render the
     * truth ("this tenant has no plan") instead of crashing. Enforcement
     * separately decides whether that state is acceptable.
     */
    public static function none(): self
    {
        return new self(null, null, [], [], null, null, false);
    }

    /**
     * Normalise a bound date to the immutable type the rest of this object uses.
     */
    public static function toImmutable(?CarbonInterface $when): ?CarbonImmutable
    {
        return $when === null ? null : CarbonImmutable::instance($when);
    }

    /**
     * The template this resolves to, or null when unsubscribed.
     */
    public function plan(): ?Plan
    {
        return $this->plan;
    }

    public function subscription(): ?TenantSubscription
    {
        return $this->subscription;
    }

    /**
     * @return array<string, int|float>
     */
    public function limits(): array
    {
        return $this->limits;
    }

    /**
     * @return array<string, bool>
     */
    public function features(): array
    {
        return $this->features;
    }

    /**
     * One limit's ceiling, or null when nothing sets one — which callers must
     * read as "unbounded", not "zero".
     */
    public function limit(PlanLimit|string $key): int|float|null
    {
        $limit = $key instanceof PlanLimit ? $key : PlanLimit::parseKey($key);

        return $this->limits[$limit->value] ?? null;
    }

    /**
     * Whether a feature is granted.
     */
    public function grants(string $featureKey): bool
    {
        return \App\Services\Plans\FeatureRegistry::has($featureKey) && ($this->features[$featureKey] ?? false);
    }

    /**
     * When the paid term ends, including any live time extension.
     *
     * Null means perpetual.
     */
    public function expiresAt(): ?CarbonInterface
    {
        return $this->expiresAt;
    }

    public function graceEndsAt(): ?CarbonInterface
    {
        return $this->graceEndsAt;
    }

    /**
     * Whether the term is over.
     *
     * Derived from the dates rather than from `status`, because `status` is
     * only as fresh as whatever last wrote it: an `active` row whose `ends_at`
     * has passed must not be treated as live just because no job has run yet.
     */
    public function isExpired(): bool
    {
        return $this->expiresAt !== null && $this->expiresAt->isPast();
    }

    /**
     * Whether the term is over but the grace window is still open.
     */
    public function isInGrace(): bool
    {
        return $this->isExpired()
            && $this->graceEndsAt !== null
            && $this->graceEndsAt->isFuture();
    }

    /**
     * Whether the tenant may create anything.
     *
     * Read-only once expired, so a lapsed customer can still read and export
     * their data but cannot grow it.
     */
    public function allowsWrite(): bool
    {
        return $this->allowsWrite;
    }

    /**
     * Whether this tenant may create anything at all, i.e. is not merely
     * read-only but entirely unsubscribed.
     */
    public function isSubscribed(): bool
    {
        return $this->subscription !== null;
    }

    /**
     * A compact, log-safe description of what was resolved and why.
     *
     * The layers are named because "which value won" is the question an
     * operator asks when a tenant is capped lower or higher than expected.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'plan' => $this->plan?->slug,
            'limits' => $this->limits,
            'features' => $this->features,
            'expires_at' => $this->expiresAt?->toIso8601String(),
            'expired' => $this->isExpired(),
            'in_grace' => $this->isInGrace(),
            'allows_write' => $this->allowsWrite,
        ];
    }
}
