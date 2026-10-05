<?php

declare(strict_types=1);

namespace App\Actions\Features;

use App\Models\Central\Feature;

/**
 * Edit a catalogue entry, including renaming its `key`.
 *
 * A rename is allowed for the same reason deleting is: grants already recorded
 * keep the old key, and they keep working. What the rename changes is what new
 * forms may submit.
 *
 * @see DeleteFeature
 */
final class UpdateFeature
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function handle(Feature $feature, array $attributes): Feature
    {
        $feature->fill($attributes);

        $feature->save();

        return $feature;
    }
}
