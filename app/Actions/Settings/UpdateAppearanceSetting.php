<?php

declare(strict_types=1);

namespace App\Actions\Settings;

use App\Models\Primary\TenantSetting;

/**
 * Persist a tenant appearance preference (Step 11.4).
 *
 * `updateOrCreate` keyed on the setting name rather than an insert, because the
 * row is a *singleton per key* — there is no history to keep and no second row
 * to reconcile. The value is stored as written; the `tenant_primary_color()`
 * helper re-validates it on the way out to the page's CSS, so a hand-edited row
 * can never inject anything into a stylesheet.
 */
final class UpdateAppearanceSetting
{
    public function handle(string $key, string $value): TenantSetting
    {
        return TenantSetting::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $value],
        );
    }
}
