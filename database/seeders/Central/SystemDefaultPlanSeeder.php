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
                    PlanLimit::MAX_USERS_ALLOWED->value => PlanLimit::MAX_USERS_ALLOWED->defaultValue(),
                    PlanLimit::MAX_OPERATIONAL_DATABASES->value => PlanLimit::MAX_OPERATIONAL_DATABASES->defaultValue(),
                    PlanLimit::MAX_DATABASE_SIZE_MB->value => PlanLimit::MAX_DATABASE_SIZE_MB->defaultValue(),
                    PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->defaultValue(),
                ],
                'features_json' => [],
                'is_system_default' => true,
            ]
        );
    }
}
