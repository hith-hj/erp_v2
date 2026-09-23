<?php

declare(strict_types=1);

namespace Database\Seeders\Primary;

use App\Models\Primary\TenantSetting;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

final class TenantSettingsSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Default tenant-local settings (Spec §26: tenant primary seed includes
     * default settings). Idempotent — existing keys are never overwritten.
     *
     * @var array<string, string>
     */
    public const DEFAULTS = [
        'locale' => 'en',
        'timezone' => 'UTC',
    ];

    public function run(): void
    {
        foreach (self::DEFAULTS as $key => $value) {
            TenantSetting::firstOrCreate(['key' => $key], ['value' => $value]);
        }
    }
}
