<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Enums\DatabaseStatus;
use App\Enums\TenantStatus;
use App\Http\Controllers\Controller;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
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
}
