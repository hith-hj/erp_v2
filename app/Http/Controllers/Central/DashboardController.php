<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Enums\DatabaseStatus;
use App\Enums\TenantStatus;
use App\Http\Controllers\Controller;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Central admin dashboard (Step 11.3).
 *
 * Read-only usage overview: how many tenants exist, how many are active, and
 * how much storage the platform is using (Spec §35 "Central visibility").
 */
final class DashboardController extends Controller
{
    public function index(): View
    {
        return view('central.dashboard', [
            'tenantCount' => Tenant::query()->count(),
            'activeTenantCount' => Tenant::query()->where('status', TenantStatus::ACTIVE)->count(),
            'planCount' => Plan::query()->count(),
            'databaseCount' => TenantDatabase::query()->count(),
            'totalSizeBytes' => (int) TenantDatabase::query()->sum('size_bytes'),
            'activeDatabaseCount' => TenantDatabase::query()
                ->where('status', DatabaseStatus::ACTIVE)
                ->count(),
        ]);
    }

    /**
     * The signed-in central administrator's own account screen.
     */
    public function profile(Request $request): View
    {
        return view('central.profile', [
            'user' => $request->user('central'),
        ]);
    }

    /**
     * Central application settings. Appearance preferences (theme, direction,
     * side-nav style) are stored per device in the browser, so this screen is
     * informational.
     */
    public function settings(): View
    {
        return view('central.settings', [
            'centralHost' => central_host(),
            'locale' => (string) config('app.locale', 'en'),
        ]);
    }
}
