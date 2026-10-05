<?php

declare(strict_types=1);

namespace App\Actions\Plans;

use App\Models\Central\Plan;

/**
 * Retire a plan template, or bring a retired one back.
 *
 * Retiring is a one-way *picker* switch, never a delete: the template leaves the
 * assign list, but the subscriptions and the billing history that point at it
 * keep working. Deleting a template that tenants are still bound to would
 * silently republish their limits, so this is the only way it ever leaves the
 * catalogue.
 */
final class SetPlanTemplateAvailability
{
    public function handle(Plan $plan, bool $available): Plan
    {
        $plan->is_active = $available;

        $plan->save();

        return $plan;
    }
}
