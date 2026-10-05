<?php

declare(strict_types=1);

namespace App\Http\Requests\Central;

use App\Models\Central\Plan;

/**
 * Create a plan template.
 */
final class StorePlanRequest extends PlanRequest
{
    protected function plan(): ?Plan
    {
        return null;
    }
}
