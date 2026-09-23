<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Exceptions\PlanLimitExceededException;
use App\Exceptions\TenantException;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\User;
use App\Services\Database\OperationalDatabaseManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Validate the selected operational data-source before any connection is made
 * (Step 7.5 / Spec §12, §16).
 *
 * The data-source identifier lives in the session as a safe ULID only — never
 * credentials. Every request re-validates, in this order:
 *
 *  1. tenant ownership + `type = operational` + `status = active`
 *     (never `TenantDatabase::find($id)` without tenant scoping),
 *  2. re-checked plan limits,
 *  3. the authenticated tenant user's `user_database_access` grant.
 *
 * Any failure is fail-closed. When no data-source has been selected yet the
 * tenant's default operational database is used (provisioning always creates
 * one) and remembered in the session.
 */
final class EnsureDataSourceAccess
{
    /**
     * Session key holding the selected data-source ULID (safe identifier only).
     */
    public const SESSION_KEY = 'ds_ulid';

    /**
     * Request attribute holding the validated data-source for later middleware.
     */
    public const DATA_SOURCE_ATTRIBUTE = 'tenancy.data_source';

    public function __construct(
        private OperationalDatabaseManager $manager,
    ) {}

    /**
     * Resolve the data-source for the given safe identifier.
     *
     * `null` resolves the tenant's default operational database. The lookup is
     * always tenant-scoped: an identifier belonging to another tenant simply
     * resolves to `null`.
     */
    public static function resolveFor(Tenant $tenant, ?string $ulid): ?TenantDatabase
    {
        $query = $tenant->databases()
            ->where('type', DatabaseType::OPERATIONAL)
            ->where('status', DatabaseStatus::ACTIVE);

        if ($ulid !== null) {
            $query->whereKey($ulid);
        } else {
            $query->where('is_default', true)->orderBy('created_at');
        }

        return $query->first();
    }

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = IdentifyTenant::tenantFrom($request);

        if ($tenant === null) {
            abort(503, 'Tenant context has not been resolved.');
        }

        $selectedUlid = $this->selectedUlid($request);

        $dataSource = $this->resolveFor($tenant, $selectedUlid);

        if ($dataSource === null) {
            if ($selectedUlid !== null) {
                // Stale or forged identifier: drop it and refuse the request.
                $this->forgetSelection($request);

                abort(403, 'The selected data source is not available for this tenant.');
            }

            // Nothing selected yet: requests that do not touch operational
            // data are still served. InitializeOperationalDatabase performs
            // the default-data-source initialisation.
            return $next($request);
        }

        if (! $this->userCanAccess($request, $dataSource)) {
            $this->forgetSelection($request);

            abort(403, 'You do not have access to the selected data source.');
        }

        $this->assertWithinPlanLimits($tenant);

        $request->attributes->set(self::DATA_SOURCE_ATTRIBUTE, $dataSource);

        if ($selectedUlid === null) {
            // Remember the auto-selected default so subsequent requests are
            // stable (Spec §7: a tenant always interacts with the default
            // operational database until another one is selected).
            $this->rememberSelection($request, (string) $dataSource->id);
        }

        return $next($request);
    }

    private function selectedUlid(Request $request): ?string
    {
        if (! $request->hasSession()) {
            return null;
        }

        $ulid = $request->session()->get(self::SESSION_KEY);

        return is_string($ulid) && $ulid !== '' ? $ulid : null;
    }

    private function rememberSelection(Request $request, string $ulid): void
    {
        if ($request->hasSession()) {
            $request->session()->put(self::SESSION_KEY, $ulid);
        }
    }

    private function forgetSelection(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->forget(self::SESSION_KEY);
        }
    }

    private function userCanAccess(Request $request, TenantDatabase $dataSource): bool
    {
        $user = $request->user('tenant');

        return $user instanceof User && $user->canAccessDatabase($dataSource);
    }

    private function assertWithinPlanLimits(Tenant $tenant): void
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
