<?php

declare(strict_types=1);

namespace Database\Factories\Central;

use App\Models\Central\Feature;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A catalogue entry for something a plan may grant.
 *
 * The key is the whole identity of a feature — grants reference it as free
 * text — so the factory generates a dotted, namespaced one (`reporting.export`
 * shaped) rather than a sentence, and each call gets a distinct key so several
 * features can coexist in one test.
 */
final class FeatureFactory extends Factory
{
    protected $model = Feature::class;

    public function definition(): array
    {
        $key = fake()->unique()->words(2, true).'.'.fake()->word();

        return [
            'key' => str_replace(' ', '-', $key),
            'name' => ucfirst(fake()->unique()->words(2, true)),
            'description' => fake()->sentence(6),
            'type' => 'bool',
        ];
    }

    /**
     * A feature of the other declared types (`limit`, `quota`).
     */
    public function ofType(string $type): static
    {
        return $this->state(fn (): array => ['type' => $type]);
    }
}
