<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireOperationalDatabase;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\User as PrimaryUser;
use App\Services\Auth\PlanLimitHttpGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Operational operational database listing and selection (Step 10.1 / Spec §16).
 *
 * The selected operational database is stored in the session as a **safe ULID only**;
 * credentials never touch the session. Every later request re-validates the
 * identifier through {@see RequireOperationalDatabase} before any connection is
 * made, so a tampered session value can never reach a database.
 */
final class OperationalDatabaseController extends Controller
{
    public function __construct(private PlanLimitHttpGuard $access) {}

    /**
     * List the operational databases this tenant user is allowed to select.
     *
     * Only *explicitly granted* (`user_database_access`) active operational
     * databases are listed: the screen is a selector, not a discovery tool for
     * data the user cannot open.
     */
    public function index(Request $request): View
    {
        $tenant = tenant();
        $user = $this->user($request);

        $granted = $user->databases()->pluck('tenant_database_id')->all();

        $operationalDatabases = $tenant->databases()
            ->where('type', DatabaseType::OPERATIONAL)
            ->where('status', DatabaseStatus::ACTIVE)
            ->whereIn('id', $granted)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        return view('tenant.operational-databases.index', [
            'tenant' => $tenant,
            'operationalDatabases' => $operationalDatabases,
            'selectedId' => $this->selectedUlid($request),
        ]);
    }

    /**
     * Select an operational database for the current session (Spec §16).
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

        $tenant = tenant();
        $user = $this->user($request);

        $operationalDatabase = RequireOperationalDatabase::resolveFor($tenant, $validated['database']);

        if (! $operationalDatabase instanceof TenantDatabase) {
            // Unknown, foreign, non-operational, inactive — all indistinguishable
            // to the caller, so nothing about other tenants leaks.
            abort(404);
        }

        $this->access->assertWithinPlanLimits($tenant);

        if (! $user->canAccessDatabase($operationalDatabase)) {
            abort(403, 'You do not have access to the selected operational database.');
        }

        // Safe identifier only (Spec §16, §27).
        $request->session()->put(RequireOperationalDatabase::SESSION_KEY, (string) $operationalDatabase->id);

        return redirect()
            ->route('tenant.operational-databases.index')
            ->with('status', 'Data source "'.$operationalDatabase->name.'" selected.');
    }

    /**
     * The authenticated tenant user.
     *
     * The route is behind `auth:tenant`, so the guard has always resolved by
     * the time a controller runs; the null check is therefore defensive only.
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

        $ulid = $request->session()->get(RequireOperationalDatabase::SESSION_KEY);

        return is_string($ulid) && $ulid !== '' ? $ulid : null;
    }
}
