<?php

declare(strict_types=1);

use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Services\Tenancy\OperationalDatabaseContext;
use App\Services\Tenancy\TenantContext;

if (! function_exists('normalize_host')) {
    /**
     * Normalize a request host for registry lookups.
     *
     * Hosts are compared in lowercase without port or trailing dot. Normalizing
     * (rather than trusting) the request host keeps tenant resolution immune to
     * case/port/dot variants (Spec §12, §27).
     */
    function normalize_host(?string $host): string
    {
        if ($host === null) {
            return '';
        }

        $host = mb_strtolower(mb_trim($host));

        if (str_contains($host, ':')) {
            $host = (string) mb_strstr($host, ':', true);
        }

        return mb_rtrim($host, '.');
    }
}

if (! function_exists('central_host')) {
    /**
     * The configured central admin host (never derived from request input).
     */
    function central_host(): string
    {
        return normalize_host((string) config('app.central_host', config('tenancy.central_host', 'admin.localhost')));
    }
}

if (! function_exists('is_central_host')) {
    /**
     * Whether the given host is the configured central admin host.
     */
    function is_central_host(?string $host): bool
    {
        $normalized = normalize_host($host);

        return $normalized !== '' && $normalized === central_host();
    }
}

if (! function_exists('is_platform_host')) {
    function is_platform_host(?string $host): bool
    {
        return normalize_host($host) === normalize_host((string) config('tenancy.platform_host', 'platform.localhost'));
    }
}

if (! function_exists('primary_foreground')) {
    function primary_foreground(string $rgb): string
    {
        $channels = array_map(static function ($channel): float {
            $value = (int) $channel / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, explode(' ', $rgb));
        $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];

        return $luminance > 0.179 ? '#000000' : '#ffffff';
    }
}

if (! function_exists('primary_text_color')) {
    function primary_text_color(string $rgb, bool $dark = false): string
    {
        $channels = array_map('intval', explode(' ', $rgb));
        for ($step = 0; $step <= 20; $step++) {
            $amount = $step / 20;
            $mixed = array_map(static fn ($channel) => (int) round($channel * (1 - $amount) + ($dark ? 255 : 0) * $amount), $channels);
            $linear = array_map(static function ($channel): float {
                $value = $channel / 255;

                return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
            }, $mixed);
            $luminance = 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
            if ($dark ? $luminance >= 0.35 : $luminance <= 0.13) {
                return 'rgb('.implode(' ', $mixed).')';
            }
        }

        return $dark ? '#ffffff' : '#000000';
    }
}

if (! function_exists('tenants_storage_path')) {
    /**
     * Absolute path inside the per-tenant storage root.
     *
     * All segments are expected to be framework-generated identifiers (ULIDs),
     * never raw request input (Spec §11, §36).
     */
    function tenants_storage_path(string ...$segments): string
    {
        $root = (string) config('tenancy.storage_path', storage_path('app/tenants'));

        if ($segments === []) {
            return $root;
        }

        return $root.DIRECTORY_SEPARATOR.implode(DIRECTORY_SEPARATOR, $segments);
    }
}

if (! function_exists('tenant')) {
    /**
     * Get the current request-scoped tenant.
     */
    function tenant(): ?Tenant
    {
        return app(TenantContext::class)->tenant();
    }
}

if (! function_exists('operationalDatabase')) {
    /**
     * Get the currently selected operational database.
     */
    function operationalDatabase(): ?TenantDatabase
    {
        return app(OperationalDatabaseContext::class)->operationalDatabase();
    }
}

if (! function_exists('tenant_primary_color')) {
    /**
     * The tenant's configured primary colour as a `#rrggbb` hex string.
     *
     * Reads the `primary_color` key from the tenant's own `tenant_settings`
     * table. Anything missing or malformed falls back to the default indigo so
     * an invalid value can never reach the page's CSS custom property (the
     * settings form validates the value on write as well).
     */
    function tenant_primary_color(string $fallback = '#4338ca'): string
    {
        if (tenant() === null) {
            return $fallback;
        }

        try {
            $value = App\Models\Primary\TenantSetting::query()
                ->where('key', 'primary_color')
                ->value('value');
        } catch (Throwable) {
            return $fallback;
        }

        if (is_string($value) && preg_match('/^#([0-9a-fA-F]{6})$/', mb_trim($value)) === 1) {
            return mb_trim($value);
        }

        return $fallback;
    }
}

if (! function_exists('tenant_can')) {
    /**
     * Whether the signed-in tenant user holds the given ability.
     *
     * Blade's `@can` resolves the *default* guard, which is `central`, so it
     * always reports false on tenant screens. This reads the tenant guard
     * explicitly and delegates to the same Gate policies as the route's `can:`
     * middleware, so a button and the route behind it agree.
     *
     * The same expansion applies as for the Gate: a write verb satisfies its
     * resource's read verb, and a wildcard covers the whole resource.
     */
    function tenant_can(string $ability): bool
    {
        $user = auth('tenant')->user();

        return $user instanceof App\Models\Primary\User && Illuminate\Support\Facades\Gate::forUser($user)->allows($ability);
    }
}

/** Format quantities, money and rates for display without changing stored precision. */
function display_decimal(string|int|null $value): string
{
    return App\Support\DecimalDisplay::format($value);
}

/** Format money for display without changing stored or submitted amounts. */
function display_money(string|int|null $value): string
{
    return App\Support\DecimalDisplay::format($value, App\Support\MoneyDisplay::precision());
}

function workspace_datetime(DateTimeInterface|string|null $value, string $format = 'Y-m-d H:i:s'): string
{
    return App\Support\WorkspaceTime::display($value, $format);
}
