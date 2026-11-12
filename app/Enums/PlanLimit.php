<?php

declare(strict_types=1);

namespace App\Enums;

use InvalidArgumentException;

/**
 * The limit keys a plan template may carry in `limits_json`, and a per-tenant
 * subscription may override.
 *
 * This is the limit registry: each key owns its label, unit, default and
 * enforcing guard. Exhaustive definitions make an incomplete addition fail
 * immediately instead of appearing as a setting that nothing enforces.
 */
enum PlanLimit: string
{
    /** All non-deleted users, including inactive accounts and administrators. Defaults to 1. */
    case MAX_USERS_ALLOWED = 'max_users_allowed';

    /**
     * How many `active` operational databases a tenant may hold. Enforced at
     * provision time only — re-applying it at runtime would reject a tenant
     * that is legitimately *at* its cap.
     */
    case MAX_OPERATIONAL_DATABASES = 'max_operational_databases';

    /**
     * Per-database size ceiling in MB.
     *
     * Enforced for active operational databases at provisioning and runtime.
     */
    case MAX_DATABASE_SIZE_MB = 'max_database_size_mb';

    /**
     * Aggregate ceiling in MB across all of a tenant's active operational
     * databases. Enforced both at provision time and at runtime.
     */
    case MAX_TOTAL_DATABASE_SIZE_MB = 'max_total_database_size_mb';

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

    /** @return array{label: string, unit: string, default: int|null, guard: class-string} */
    public function definition(): array
    {
        return match ($this) {
            self::MAX_USERS_ALLOWED => [
                'label' => 'Users', 'unit' => 'count', 'default' => 1,
                'guard' => \App\Services\Users\UserLimitGuard::class,
            ],
            self::MAX_OPERATIONAL_DATABASES => [
                'label' => 'Operational databases', 'unit' => 'count', 'default' => 1,
                'guard' => \App\Services\Database\DatabaseLimitGuard::class,
            ],
            self::MAX_DATABASE_SIZE_MB => [
                'label' => 'Per database (MB)', 'unit' => 'MB', 'default' => 25,
                'guard' => \App\Services\Database\DatabaseLimitGuard::class,
            ],
            self::MAX_TOTAL_DATABASE_SIZE_MB => [
                'label' => 'Total storage (MB)', 'unit' => 'MB', 'default' => 25,
                'guard' => \App\Services\Database\DatabaseLimitGuard::class,
            ],
        };
    }

    public function label(): string
    {
        return __($this->definition()['label']);
    }

    public function defaultValue(): ?int
    {
        return $this->definition()['default'];
    }
}
