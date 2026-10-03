<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a {@see \App\Models\Central\SubscriptionExtension} adds on top of a
 * live subscription.
 *
 * The three kinds map onto the three reasons a tenant used to have to leave a
 * plan: run out of time, need a feature the plan lacks, or need a different
 * limit than the plan sets.
 */
enum ExtensionKind: string
{
    /** Extends the term: `extra_days` pushes `ends_at` out. */
    case TIME = 'time';

    /** Grants (or revokes) one feature key for the extension's window. */
    case FEATURE = 'feature';

    /** Adjusts one {@see PlanLimit} key by `limit_delta`. */
    case LIMIT = 'limit';
}
