<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Exceptions\PlanLimitExceededException;
use App\Exceptions\TenantException;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureDataSourceAccess;
use App\Http\Middleware\IdentifyTenant;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\User as PrimaryUser;
use App\Services\Database\OperationalDatabaseManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Operational data-source listing and selection (Step 10.1 / Spec §16).
 *
 * The selected data source is stored in the session as a **safe ULID only**;
 * credentials never touch the session. Every later request re-validates the
 * identifier through {@see EnsureDataSourceAccess} before any connection is
 * made, so a tampered session value can never reach a database.
 */
final class DataSourceController extends Controller
{
    public function __construct(
        private OperationalDatabaseManager $manager,
    ) {}

    /**
     * List the operational data sources this tenant user is allowed to select.
     *
     * Only *explicitly granted* (`user_database_access`) active operational
     * databases are listed: the screen is a selector, not a discovery tool for
     * data the user cannot open.
     */
    public function index(Request $request): View
    {
        $tenant = $this->tenant($request);
        $user = $this->user($request);

        $granted = $user->databases()->pluck('tenant_database_id')->all();

        $dataSources = $tenant->databases()
            ->where('type', DatabaseType::OPERATIONAL)
            ->where('status', DatabaseStatus::ACTIVE)
            ->whereIn('id', $granted)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        return view('tenant.databases.index', [
            'tenant' => $tenant,
            'dataSources' => $dataSources,
            'selectedId' => $this->selectedUlid($request),
        ]);
    }

    /**
     * Select an operational data source for the current session (Spec §16).
     *
     * Order of checks — all of them fail closed:
     *  1. the caller is an authenticated tenant user,
     *  2. the identifier resolves to an `operational`, `active` database that
     *     belongs to *this* tenant (tenant-scoped query, never an unscoped
     *     `TenantDatabase::find()`),
     *  3. the tenant is still within its plan limits,
     *  4. the user holds an explicit `user_database_access` grant.
     */
    public function select(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'database' => ['required', 'string', 'max:64'],
        ]);

        $tenant = $this->tenant($request);
        $user = $this->user($request);

        $dataSource = EnsureDataSourceAccess::resolveFor($tenant, $validated['database']);

        if (! $dataSource instanceof TenantDatabase) {
            // Unknown, foreign, non-operational, inactive — all indistinguishable
            // to the caller, so nothing about other tenants leaks.
            abort(404);
        }

        $this->assertWithinPlanLimits($tenant);

        if (! $user->canAccessDatabase($dataSource)) {
            abort(403, 'You do not have access to the selected data source.');
        }

        // Safe identifier only (Spec §16, §27).
        $request->session()->put(EnsureDataSourceAccess::SESSION_KEY, (string) $dataSource->id);

        return redirect()
            ->route('tenant.databases.index')
            ->with('status', 'Data source "'.$dataSource->name.'" selected.');
    }

    /**
     * The tenant resolved for this request by IdentifyTenant.
     */
    private function tenant(Request $request): Tenant
    {
        $tenant = IdentifyTenant::tenantFrom($request);

        if (! $tenant instanceof Tenant) {
            abort(503, 'Tenant context has not been resolved.');
        }

        return $tenant;
    }

    /**
     * The authenticated tenant user (the route is behind `auth:tenant`).
     */
    private function user(Request $request): PrimaryUser
    {
        $user = $request->user('tenant');

        if (! $user instanceof PrimaryUser) {
            abort(401);
        }

        return $user;
    }

    private function selectedUlid(Request $request): ?string
    {
        if (! $request->hasSession()) {
            return null;
        }

        $ulid = $request->session()->get(EnsureDataSourceAccess::SESSION_KEY);

        return is_string($ulid) && $ulid !== '' ? $ulid : null;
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
