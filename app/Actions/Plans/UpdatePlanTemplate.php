<?php

declare(strict_types=1);

namespace App\Actions\Plans;

use App\Exceptions\StaleRecordException;
use App\Models\Central\Plan;

/**
 * Edit an existing plan template.
 *
 * The write goes through {@see \App\Models\Concerns\HasVersion::saveWithVersion()}
 * against the version the form was rendered with, and **refuses rather than
 * losing an edit** when two admins have the same template open: the second save
 * would otherwise silently overwrite the first, and a plan template is the
 * thing every tenant's limits are resolved through.
 *
 * The assertion happens inside the save, so a refusal leaves nothing written and
 * the caller can hand the admin their own input back with the conflict
 * explained.
 */
final class UpdatePlanTemplate
{
    /**
     * @param  array<string, mixed>  $attributes  already normalised; must not
     *                                            carry `slug`, which is the
     *                                            stable handle and never changes
     *
     * @throws StaleRecordException when the version no longer matches
     */
    public function handle(Plan $plan, array $attributes, int $expectedVersion): Plan
    {
        \App\Services\Plans\FeatureRegistry::assertKnownKeys($attributes['features_json'] ?? []);

        $plan->fill($attributes);

        $plan->saveWithVersion($expectedVersion);

        return $plan;
    }
}
