<?php

declare(strict_types=1);

namespace App\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

final class DecimalDisplay
{
    /** Presentation only: never use this rounded value as a stored amount or input default. */
    public static function format(string|int|null $value, int $places = 3): string
    {
        if ($value === null || $value === '' || $value === '—') {
            return '—';
        }

        return (string) BigDecimal::of($value)->toScale($places, RoundingMode::HalfUp);
    }
}
