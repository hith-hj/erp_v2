<?php

declare(strict_types=1);

namespace App\Enums;

use InvalidArgumentException;

/**
 * The limit keys a plan template may carry in `limits_json`, and a per-tenant
 * subscription may override.
 *
 * The three that existed as physical columns on `plans` are the ones the
 * current {@see \App\Services\Database\PlanLimitGuard} enforces. They are
 * named here so a typo inside a JSON blob fails loudly instead of silently
 * enforcing nothing — an unknown key in `overrides_json` would otherwise
 * override a limit the guard still reads, with a value nothing checks.
 *
 * New limits are added here rather than as a column, which is the whole point
 * of moving to JSON: extending the plan model must not require a migration.
 */
enum PlanLimit: string
{
    /**
     * How many `active` operational databases a tenant may hold. Enforced at
     * provision time only — re-applying it at runtime would reject a tenant
     * that is legitimately *at* its cap.
     */
    case MAX_OPERATIONAL_DATABASES = 'max_operational_databases';

    /**
     * Per-database size ceiling in MB.
     *
     * Stored and surfaced since the original schema, but never enforced by the
     * guard — which only knows about the count and the aggregate. Kept as a
     * known key so it can be enforced without another migration.
     */
    case MAX_DATABASE_SIZE_MB = 'max_database_size_mb';

    /**
     * Aggregate ceiling in MB across all of a tenant's active operational
     * databases. Enforced both at provision time and at runtime.
     */
    case MAX_TOTAL_DATABASE_SIZE_MB = 'max_total_database_size_mb';

    /**
     * Per-tenant domains count.
     * this limit the number of domains a tenant can have.
     */
    case MAX_DOMAINS_COUNT = 'max_domains_count';

    /**
     * Every key a limit blob may legitimately contain.
     *
     * @return array<int, string>
     */
    public static function keys(): array
    {
        return array_map(
            static fn (self $limit): string => $limit->value,
            self::cases(),
        );
    }

    /**
     * Resolve a key to its case.
     *
     * @throws InvalidArgumentException on an unknown key
     */
    public static function parseKey(string $key): self
    {
        return self::tryFrom($key)
            ?? throw new InvalidArgumentException(
                'Unknown plan limit ['.$key.']. Expected one of: '.implode(', ', self::keys()).'.'
            );
    }

    /**
     * Reject unknown keys in a limits blob.
     *
     * @param  array<string, mixed>  $limits
     *
     * @throws InvalidArgumentException listing every unknown key at once, so
     *                                  one correction fixes the whole blob
     */
    public static function assertKnownKeys(array $limits): void
    {
        $unknown = array_diff(array_keys($limits), self::keys());

        if ($unknown === []) {
            return;
        }

        throw new InvalidArgumentException(
            'Unknown plan limit(s): '.implode(', ', $unknown)
                .'. Expected one of: '.implode(', ', self::keys()).'.'
        );
    }

    /**
     * Cast a stored limit value to a number.
     *
     * JSON round-trips integers and floats, but a hand-edited blob may carry a
     * numeric string. Coerced here so a comparison against it is a comparison
     * of numbers rather than PHP's string ordering.
     */
    public static function coerceNumber(int|float|string $value): int|float
    {
        return is_string($value) ? (float) $value : $value;
    }
}
