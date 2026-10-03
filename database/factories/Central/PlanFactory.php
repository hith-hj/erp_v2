<?php

declare(strict_types=1);

namespace Database\Factories\Central;

use App\Enums\PlanLimit;
use App\Models\Central\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

final class PlanFactory extends Factory
{
    protected $model = Plan::class;

    public function definition(): array
    {
        return [
            'name' => 'plan-'.fake()->unique()->numberBetween(1, 1_000_000),
            'slug' => 'plan-'.fake()->unique()->slug(),
            'description' => fake()->sentence(6),
            'limits_json' => [
                PlanLimit::MAX_OPERATIONAL_DATABASES->value => 2,
                PlanLimit::MAX_DATABASE_SIZE_MB->value => 25,
                PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value => 100,
            ],
            'features_json' => [],
            'is_active' => true,
            // Mirrors `limits_json` so the pre-resolver PlanLimitGuard — which
            // still reads the legacy columns — behaves identically in tests.
            'max_operational_databases' => 2,
            'max_database_size_mb' => 25,
            'max_total_database_size_mb' => 100,
            'is_system_default' => false,
        ];
    }

    /**
     * A template that inherits from another, silently keeping every limit the
     * parent declares.
     */
    public function inheriting(Plan $parent): static
    {
        return $this->state(fn (): array => [
            'parent_id' => $parent->id,
            'limits_json' => [],
        ]);
    }

    /**
     * A template granting the given features.
     *
     * @param  array<int, string>  $keys
     */
    public function granting(array $keys): static
    {
        return $this->state(function () use ($keys): array {
            $features = [];

            foreach ($keys as $key) {
                $features[$key] = ['enabled' => true];
            }

            return ['features_json' => $features];
        });
    }
}
