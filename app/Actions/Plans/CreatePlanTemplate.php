<?php

declare(strict_types=1);

namespace App\Actions\Plans;

use App\Models\Central\Plan;

/**
 * Create a plan template in the central catalogue (Spec §5, §28).
 *
 * Nothing on this screen can bind a tenant to anything, so a template is
 * written as a plain row: the limits and features it carries are *declarations*
 * about a shape, not an entitlement anyone holds yet.
 */
final class CreatePlanTemplate
{
    /**
     * @param  array<string, mixed>  $attributes  already normalised — in
     *                                            particular a blank limit or
     *                                            feature must be absent, not
     *                                            null or false
     */
    public function handle(array $attributes): Plan
    {
        \App\Services\Plans\FeatureRegistry::assertKnownKeys($attributes['features_json'] ?? []);

        $plan = new Plan($attributes);

        $plan->save();

        return $plan;
    }
}
