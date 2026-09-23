<?php

declare(strict_types=1);

namespace Database\Factories\Operational;

use App\Models\Operational\Material;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

final class MaterialFactory extends Factory
{
    protected $model = Material::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'description' => fake()->sentence(6),
            // Logical reference to primary.users.id — any ULID is valid here.
            'created_by_user_id' => (string) Str::ulid(),
        ];
    }
}
