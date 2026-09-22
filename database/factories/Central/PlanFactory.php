<?php

declare(strict_types=1);

namespace Database\Factories\Central;

use App\Models\Central\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

final class PlanFactory extends Factory
{
    protected $model = Plan::class;

    public function definition(): array
    {
        return [
            'name' => 'plan-'.fake()->unique()->numberBetween(1, 1_000_000),
            'description' => fake()->sentence(6),
            'max_operational_databases' => 2,
            'max_database_size_mb' => 25,
            'max_total_database_size_mb' => 100,
            'is_system_default' => false,
        ];
    }
}
