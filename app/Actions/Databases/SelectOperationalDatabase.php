<?php

declare(strict_types=1);

namespace App\Actions\Databases;

use App\Exceptions\PlanLimitExceededException;
use App\Http\Middleware\RequireOperationalDatabase;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\User as PrimaryUser;
use App\Services\Auth\PlanLimitHttpGuard;
use App\Services\Database\DatabaseLimitGuard;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Persist the workspace's active operational database until it is changed.
 *
 * Every check fails closed, and the order matters — the cheap ownership check
 * comes before the expensive plan check, and neither happens before the
 * identifier is resolved *within this tenant*:
 *
 *  1. the identifier resolves to an `operational`, `active` database that
 *     belongs to *this* tenant (a tenant-scoped query, never an unscoped
 *     `TenantDatabase::find()`),
 *  2. the tenant is still within its plan limits,
 *  3. the user holds an explicit `user_database_access` grant.
 *
 * A caller that cannot satisfy all three gets a 404, a 403 or a 500 — never a
 * connection, and never a hint about another tenant's identifiers.
 *
 * The central registry's default flag is authoritative across all sessions.
 */
final class SelectOperationalDatabase
{
    public function __construct(
        private DatabaseLimitGuard $limits,
    ) {}

    /**
     * @throws AuthorizationException when the identifier is not this tenant's
     * @throws PlanLimitExceededException when the tenant is over its plan caps
     */
    public function handle(Tenant $tenant, PrimaryUser $user, string $databaseId): TenantDatabase
    {
        Gate::forUser($user)->authorize('databases.select');

        return DB::connection('central')->transaction(function () use ($tenant, $user, $databaseId): TenantDatabase {
            $lockedTenant = Tenant::query()->whereKey($tenant->id)->lockForUpdate()->firstOrFail();
            $operationalDatabase = RequireOperationalDatabase::resolveFor($lockedTenant, $databaseId);

            if (! $operationalDatabase instanceof TenantDatabase) {
                // Unknown, foreign, non-operational, inactive — all indistinguishable
                // to the caller, so nothing about other tenants leaks.
                abort(404);
            }

            $this->assertWithinPlanLimits($lockedTenant);

            if (! Gate::forUser($user)->allows('select', $operationalDatabase)) {
                abort(403, __('You do not have access to the selected operational database.'));
            }

            $lockedTenant->promoteDefaultOperationalDatabase($operationalDatabase);

            return $operationalDatabase;
        });
    }

    /**
     * The plan caps are a property of the tenant, not of the selection, so this
     * mirrors {@see PlanLimitHttpGuard} — kept inline rather
     * than injected because the HTTP adapter is only meaningful on the request
     * path and this action already lives there.
     */
    private function assertWithinPlanLimits(Tenant $tenant): void
    {
        try {
            $this->limits->assertUsageWithinLimits($tenant);
        } catch (PlanLimitExceededException) {
            abort(403, 'The tenant has exceeded its plan database limits.');
        }
    }
}
