<?php

declare(strict_types=1);

namespace Database\Factories\Central;

use App\Enums\TenantStatus;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

final class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'status' => TenantStatus::PROVISIONING,
            'plan' => Plan::factory(),
        ];
    }

    public function active(): static
    {
        return $this->state(fn (): array => [
            'status' => TenantStatus::ACTIVE,
        ]);
    }
}
