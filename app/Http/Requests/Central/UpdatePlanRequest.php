<?php

declare(strict_types=1);

namespace App\Http\Requests\Central;

use App\Models\Central\Plan;

/**
 * Edit a plan template.
 *
 * The save is written through {@see \App\Models\Concerns\HasVersion::saveWithVersion()}
 * against the version this form was rendered with, so two admins editing the
 * same template cannot silently overwrite each other — the second save is
 * refused instead of winning.
 */
final class UpdatePlanRequest extends PlanRequest
{
    protected function plan(): ?Plan
    {
        $plan = $this->route('plan');

        return $plan instanceof Plan ? $plan : Plan::query()->findOrFail($plan);
    }

    /**
     * The version the form was rendered with.
     */
    public function version(): int
    {
        return (int) $this->input('version');
    }
}
