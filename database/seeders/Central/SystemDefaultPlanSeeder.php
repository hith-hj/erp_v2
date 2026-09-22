<?php

declare(strict_types=1);

namespace Database\Seeders\Central;

use App\Models\Central\Plan;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

final class SystemDefaultPlanSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Insert the system-default plan with bounded limits.
     *
     * Runs on the central connection. Idempotent via firstOrCreate.
     */
    public function run(): void
    {
        Plan::firstOrCreate(
            ['name' => 'default'],
            [
                'description' => 'System default plan — bounded limits',
                'max_operational_databases' => 1,
                'max_database_size_mb' => 25,
                'max_total_database_size_mb' => 25,
                'is_system_default' => true,
            ]
        );
    }
}
