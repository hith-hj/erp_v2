<?php

declare(strict_types=1);

namespace App\Actions\Features;

use App\Models\Central\Feature;

/**
 * Add a row to the feature catalogue (Spec §5, §28).
 *
 * The catalogue is documentation and a validation surface, not a dependency:
 * grants reference a feature by its free-text `key`, so nothing here can break
 * a live subscription.
 */
final class CreateFeature
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(array $attributes): Feature
    {
        return Feature::query()->create($attributes);
    }
}
