<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Primary\TenantSetting;
use DateTimeInterface;
use Illuminate\Support\Carbon;

final class WorkspaceTime
{
    public static function zone(): string
    {
        if (tenant() === null) {
            return 'UTC';
        }

        $attributes = request()->attributes;
        $key = 'workspace_timezone.'.tenant()->id;
        if (! $attributes->has($key)) {
            $stored = TenantSetting::query()->where('key', 'timezone')->value('value');
            $attributes->set($key, in_array($stored, timezone_identifiers_list(), true) ? $stored : 'UTC');
        }

        return $attributes->getString($key);
    }

    public static function now(): Carbon
    {
        return now(self::zone());
    }

    public static function start(string $date): string
    {
        return Carbon::parse($date, self::zone())->startOfDay()->utc()->toDateTimeString();
    }

    public static function end(string $date): string
    {
        return Carbon::parse($date, self::zone())->endOfDay()->utc()->toDateTimeString();
    }

    public static function display(DateTimeInterface|string|null $value, string $format = 'Y-m-d H:i:s'): string
    {
        return $value === null ? '—' : Carbon::parse($value, 'UTC')->setTimezone(self::zone())->format($format);
    }
}
