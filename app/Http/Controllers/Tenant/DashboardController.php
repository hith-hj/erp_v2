<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureDataSourceAccess;
use App\Models\Primary\TenantSetting;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Tenant dashboard, profile and settings (Step 11.4).
 *
 * Deliberately does **not** query the `operational` connection: the dashboard
 * is reachable even when no data source is selected (or the selected one has
 * just become unavailable), so it only reports primary/central data. Anything
 * operational lives on the `materials` and `databases` screens, which run
 * behind the data-source middleware.
 */
final class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $tenant = tenant();
        $user = $request->user('tenant');

        $grantedIds = $user?->databases()->pluck('tenant_database_id')->all() ?? [];

        $selectedId = $request->hasSession()
            ? $request->session()->get(EnsureDataSourceAccess::SESSION_KEY)
            : null;

        $selected = null;

        if (is_string($selectedId) && $tenant !== null) {
            $selected = EnsureDataSourceAccess::resolveFor($tenant, $selectedId);
        }

        return view('tenant.dashboard', [
            'tenant' => $tenant,
            'primaryDatabase' => $tenant?->primaryDatabase(),
            'accessibleDataSourceCount' => $tenant === null ? 0 : $tenant->databases()
                ->where('type', DatabaseType::OPERATIONAL)
                ->where('status', DatabaseStatus::ACTIVE)
                ->whereIn('id', $grantedIds)
                ->count(),
            'selectedDataSource' => $selected,
        ]);
    }

    public function profile(Request $request): View
    {
        return view('tenant.profile', [
            'tenant' => tenant(),
            'user' => $request->user('tenant'),
        ]);
    }

    public function settings(): View
    {
        return view('tenant.settings', [
            'tenant' => tenant(),
            'settings' => TenantSetting::query()->orderBy('key')->get(),
        ]);
    }
}
