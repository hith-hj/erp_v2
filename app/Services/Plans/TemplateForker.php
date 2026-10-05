<?php

declare(strict_types=1);

namespace App\Services\Plans;

use App\Models\Central\Plan;

/**
 * Deep-clones a plan template into a new row of the catalogue.
 *
 * Named to avoid clashing with `Database\Factories\Central\PlanFactory`: that
 * one *builds* a template for tests, this one *copies* a real one — carrying
 * the declared limits, the feature grants and the inheritance parent that make
 * the template worth copying in the first place.
 *
 * A fork keeps the source's `parent_id`, so it lands as a *sibling*. Pointing
 * it at the source instead would mean the fork silently follows every later
 * edit to it, which is the opposite of what "fork" promises.
 *
 * The copy never inherits `is_system_default`: that flag marks the bootstrap
 * template `tenant:create` falls back to, and two of them would make the
 * fallback ambiguous.
 */
final class TemplateForker
{
    /**
     * @throws \App\Exceptions\PlanException when the slug is already taken
     */
    public function fork(Plan $source, string $name, string $slug): Plan
    {
        // Checked here rather than trusted from validation: the caller is not
        // always an HTTP request, and a duplicate slug silently replaced by
        // something else would make the fork unaddressable.
        if (Plan::query()->where('slug', $slug)->exists()) {
            throw new \App\Exceptions\PlanException(
                'A plan with the slug ['.$slug.'] already exists.'
            );
        }

        $fork = new Plan([
            'name' => $name,
            'slug' => $slug,
            'description' => $source->description,
            'parent_id' => $source->parent_id,
            'limits_json' => $source->limits(),
            'features_json' => $source->features(),
            'is_active' => true,
            'is_system_default' => false,
        ]);

        // A plain save: the fork is a brand-new row, so there is no version to
        // conflict with — `HasVersion` starts it at 1 and the `Plan::saved`
        // hook drops the resolver memo so the next resolve sees it.
        $fork->save();

        return $fork;
    }
}
