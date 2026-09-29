<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\User;
use App\Services\Auth\PlanLimitHttpGuard;
use App\Services\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Validate the selected operational database before any connection is made
 * (Step 7.5 / Spec §12, §16).
 *
 * The operational database identifier lives in the session as a safe ULID only — never
 * credentials. Every request re-validates, in this order:
 *
 *  1. tenant ownership + `type = operational` + `status = active`
 *     (never `TenantDatabase::find($id)` without tenant scoping),
 *  2. re-checked plan limits,
 *  3. the authenticated tenant user's `user_database_access` grant.
 *
 * Any failure is fail-closed. When no operational database has been selected yet the
 * tenant's default operational database is used (provisioning always creates
 * one) and remembered in the session.
 */
final class RequireOperationalDatabase
{
    /**
     * Session key holding the selected operational database ULID (safe identifier only).
     */
    public const SESSION_KEY = 'operational_database_ulid';

    /**
     * Request attribute holding the validated operational database for later middleware.
     */
    public const OPERATIONAL_DATABASE_ATTRIBUTE = 'tenancy.operational_database';

    public function __construct(private PlanLimitHttpGuard $access) {}

    /**
     * Resolve the operational database for the given safe identifier.
     *
     * `null` resolves the tenant's default operational database. The lookup is
     * always tenant-scoped: an identifier belonging to another tenant simply
     * resolves to `null`.
     */
    public static function resolveFor(Tenant $tenant, ?string $ulid): ?TenantDatabase
    {
        // No explicit selection: fall back to the tenant's own definition of
        // its default operational database.
        if ($ulid === null) {
            return $tenant->defaultOperationalDatabase();
        }

        return $tenant->databases()
            ->where('type', DatabaseType::OPERATIONAL)
            ->where('status', DatabaseStatus::ACTIVE)
            ->whereKey($ulid)
            ->first();
    }

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = app(TenantContext::class)->tenant();

        if ($tenant === null) {
            abort(503, 'Tenant context has not been resolved.');
        }

        $selectedUlid = $this->selectedUlid($request);

        $operationalDatabase = $this->resolveFor($tenant, $selectedUlid);

        if ($operationalDatabase === null) {
            if ($selectedUlid !== null) {
                // Stale or forged identifier: drop it and refuse the request.
                $this->forgetSelection($request);

                abort(403, 'The selected operational database is not available for this tenant.');
            }

            // Nothing selected yet: requests that do not touch operational
            // data are still served. ConnectOperationalDatabase performs
            // the default-operational database initialisation.
            return $next($request);
        }

        if (! $this->userCanAccess($request, $operationalDatabase)) {
            $this->forgetSelection($request);

            abort(403, 'You do not have access to the selected operational database.');
        }

        $this->access->assertWithinPlanLimits($tenant);

        $request->attributes->set(self::OPERATIONAL_DATABASE_ATTRIBUTE, $operationalDatabase);

        if ($selectedUlid === null) {
            // Remember the auto-selected default so subsequent requests are
            // stable (Spec §7: a tenant always interacts with the default
            // operational database until another one is selected).
            $this->rememberSelection($request, (string) $operationalDatabase->id);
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

    private function userCanAccess(Request $request, TenantDatabase $operationalDatabase): bool
    {
        $user = $request->user('tenant');

        return $user instanceof User && $user->canAccessDatabase($operationalDatabase);
    }
}
