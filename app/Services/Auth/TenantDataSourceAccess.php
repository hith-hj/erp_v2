<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Exceptions\PlanLimitExceededException;
use App\Exceptions\TenantException;
use App\Models\Central\Tenant;
use App\Services\Database\OperationalDatabaseManager;

final class TenantDataSourceAccess
{
    public function __construct(private OperationalDatabaseManager $manager) {}

    public function assertWithinPlanLimits(Tenant $tenant): void
    {
        try {
            $this->manager->assertUsageWithinPlanLimits($tenant);
        } catch (PlanLimitExceededException) {
            abort(403, 'The tenant has exceeded its plan database limits.');
        } catch (TenantException) {
            abort(500, 'The tenant plan is not configured.');
        }
    }
}
