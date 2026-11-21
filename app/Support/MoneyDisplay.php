<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Primary\TenantSetting;

final class MoneyDisplay
{
    public const SETTING = 'money_decimal_places';

    public const DEFAULT_PLACES = 3;

    public const MAX_PLACES = 8;

    public static function precision(): int
    {
        $tenant = tenant();
        if ($tenant === null) {
            return self::DEFAULT_PLACES;
        }

        $attributes = request()->attributes;
        $key = self::SETTING.'.'.$tenant->id;
        if (! $attributes->has($key)) {
            $stored = TenantSetting::query()->where('key', self::SETTING)->value('value');
            $attributes->set($key, is_string($stored) && preg_match('/^[0-8]$/D', $stored) ? (int) $stored : self::DEFAULT_PLACES);
        }

        return $attributes->getInt($key);
    }
}
