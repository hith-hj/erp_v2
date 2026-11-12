<?php

declare(strict_types=1);

namespace App\Services\Plans;

use InvalidArgumentException;

/** Application capabilities registered in code, never dashboard input. */
final class FeatureRegistry
{
    /** @return array<string, array{name: string, description: string}> */
    public static function definitions(): array
    {
        return config('features', []);
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::definitions());
    }

    public static function has(string $key): bool
    {
        return array_key_exists($key, self::definitions());
    }

    /** @param array<string, mixed> $features */
    public static function assertKnownKeys(array $features): void
    {
        $unknown = array_diff(array_keys($features), self::keys());
        if ($unknown !== []) {
            throw new InvalidArgumentException('Unknown feature key(s): '.implode(', ', $unknown));
        }
    }
}
