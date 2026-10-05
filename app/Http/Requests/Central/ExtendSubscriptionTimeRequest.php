<?php

declare(strict_types=1);

namespace App\Http\Requests\Central;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Add days to the paid term without touching the binding.
 *
 * "Extra days" must not silently become a *perpetual* extension: a time
 * extension with no end date makes the whole subscription perpetual. So when
 * the form sends no explicit end date, the new one is derived from the current
 * one — and a subscription that is already perpetual simply stays that way.
 */
final class ExtendSubscriptionTimeRequest extends ExtendSubscriptionRequest
{
    /**
     * @return array<string, mixed>
     */
    protected function extensionRules(): array
    {
        return [
            'extra_days' => ['required', 'integer', 'min:1', 'max:3650'],
        ];
    }

    public function extraDays(): int
    {
        return (int) $this->input('extra_days');
    }

    /**
     * The new end of the term, derived from the current one when the form did
     * not name one.
     *
     * Typed on `CarbonInterface` rather than `Carbon` because
     * `TenantSubscription::$ends_at` is cast `immutable_datetime`, so
     * `effectiveEnd()` hands back a `CarbonImmutable`. A narrower hint here
     * would be a `TypeError` on every extension of a subscription that has an
     * end date at all.
     */
    public function newEndsAt(?CarbonInterface $currentEndsAt): ?CarbonInterface
    {
        // `copy()` first: on a *mutable* Carbon, `addDays()` would otherwise
        // advance the caller's own instance in place.
        return $this->endsAt()
            ?? $currentEndsAt?->copy()->addDays($this->extraDays());
    }
}
