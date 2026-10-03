<?php

declare(strict_types=1);

namespace Database\Seeders\Central;

use App\Enums\PlanLimit;
use App\Models\Central\Plan;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

final class SystemDefaultPlanSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Insert the system-default plan with bounded limits.
     *
     * Runs on the central connection. Idempotent via firstOrCreate, keyed on
     * the stable `slug` rather than the display `name` — `name` is not unique
     * now that a plan can be forked per tenant.
     */
    public function run(): void
    {
        Plan::firstOrCreate(
            ['slug' => 'default'],
            [
                'name' => 'default',
                'description' => 'System default plan — bounded limits',
                'limits_json' => [
                    PlanLimit::MAX_OPERATIONAL_DATABASES->value => 1,
                    PlanLimit::MAX_DATABASE_SIZE_MB->value => 25,
                    PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 25,
                ],
                'features_json' => [],
                'is_system_default' => true,
                // Mirrored into the legacy columns that PlanLimitGuard still
                // reads, so a freshly seeded install is capped identically
                // whichever path enforces it.
                'max_operational_databases' => 1,
                'max_database_size_mb' => 25,
                'max_total_database_size_mb' => 25,
            ]
        );
    }
}
