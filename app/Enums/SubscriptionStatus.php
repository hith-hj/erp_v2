<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Lifecycle of a tenant's subscription to a plan template.
 *
 * Distinct from {@see TenantStatus}, which describes whether the tenant itself
 * works. A tenant can be perfectly `active` while its subscription is
 * `expired` — that combination is exactly the read-only case.
 */
enum SubscriptionStatus: string
{
    /** Within its paid term; limits apply normally. */
    case ACTIVE = 'active';

    /** Past `ends_at` but inside `grace_ends_at`: allowed, with a warning. */
    case GRACE = 'grace';

    /** Past `ends_at` and out of grace: read-only. */
    case EXPIRED = 'expired';

    /** Ended by choice rather than by time. */
    case CANCELLED = 'cancelled';

    /** Replaced by a newer subscription; kept for history only. */
    case SUPERSEDED = 'superseded';

    /**
     * The single subscription a tenant is currently bound to.
     *
     * @return array<int, self>
     */
    public static function current(): array
    {
        return [self::ACTIVE, self::GRACE];
    }
}
