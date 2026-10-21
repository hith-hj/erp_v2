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
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Validate the selected operational database before any connection is made
 * (Step 7.5 / Spec §12, §16).
 *
 * The central registry stores the workspace selection. Sessions mirror only
 * its safe ULID, never credentials. Every request re-validates, in this order:
 *
 *  1. tenant ownership + `type = operational` + `status = active`
 *     (never `TenantDatabase::find($id)` without tenant scoping),
 *  2. re-checked plan limits,
 *  3. the authenticated tenant user's `user_database_access` grant.
 *
 * Only database managers can change the workspace database. Everyone resolves
 * the persisted active default, ignoring personal selections. All connections
 * still require an explicit grant and valid plan limits.
 */
final class RequireOperationalDatabase
{
    /**
     * Session key mirroring the workspace database ULID (never authoritative).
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
            abort(503, __('Tenant context has not been resolved.'));
        }

        // Sessions only mirror the selection. The central registry remains
        // authoritative, including for managers with an older session.
        $this->forgetSelection($request);
        $operationalDatabase = $this->resolveFor($tenant, null);

        if ($operationalDatabase === null) {
            abort(409, __('No operational database is selected and no active default is configured.'));
        }

        if (! $this->userCanAccess($request, $operationalDatabase)) {
            $this->forgetSelection($request);

            abort(403, __('You do not have access to the selected operational database.'));
        }

        $this->access->assertWithinPlanLimits($tenant);

        $request->attributes->set(self::OPERATIONAL_DATABASE_ATTRIBUTE, $operationalDatabase);

        $this->rememberSelection($request, (string) $operationalDatabase->id);

        return $next($request);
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

        return $user instanceof User && Gate::forUser($user)->allows('access', $operationalDatabase);
    }
}
