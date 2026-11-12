<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\PlanLimitExceededException;
use App\Exceptions\TenantException;
use App\Models\Central\Tenant;
use App\Services\Database\DatabaseLimitGuard;

/**
 * Request-path adapter turning plan-limit violations into HTTP responses.
 *
 * Kept as a thin seam so controllers and middleware never translate domain
 * exceptions themselves, and so the same domain rules yield the same status
 * code everywhere.
 */
final class PlanLimitHttpGuard
{
    public function __construct(private DatabaseLimitGuard $limits) {}

    public function assertWithinPlanLimits(Tenant $tenant): void
    {
        try {
            $this->limits->assertUsageWithinLimits($tenant);
        } catch (PlanLimitExceededException) {
            abort(403, __('The tenant has exceeded its plan database limits.'));
        } catch (TenantException) {
            abort(500, __('The tenant plan is not configured.'));
        }
    }
}
