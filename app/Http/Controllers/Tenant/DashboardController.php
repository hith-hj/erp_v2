<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireOperationalDatabase;
use App\Models\Central\Tenant;
use App\Models\Central\TenantDatabase;
use App\Models\Primary\TenantSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Tenant dashboard, profile and settings (Step 11.4).
 *
 * Deliberately does **not** query the `operational` connection: the dashboard
 * is reachable even when no operational database is selected (or the selected one has
 * just become unavailable), so it only reports primary/central data. Anything
 * operational lives on the `materials` and `databases` screens, which run
 * behind the operational database middleware.
 */
final class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $tenant = tenant();
        $user = $request->user('tenant');

        // The accessible count and the selected operational database are both derived
        // from the tenant's own databases, so they are loaded in one go rather
        // than with a separate count query and a second lookup.
        $selectedId = $request->hasSession()
            ? $request->session()->get(RequireOperationalDatabase::SESSION_KEY)
            : null;

        if ($tenant !== null) {
            $grantedIds = $user?->databases()->pluck('tenant_database_id')->all() ?? [];

            // Grants only ever reference operational databases, but the type and
            // status filters are kept explicit so a suspended or deleted
            // database can never appear as selectable.
            $tenant->setRelation('databases', $tenant->databases()
                ->where('type', DatabaseType::OPERATIONAL)
                ->where('status', DatabaseStatus::ACTIVE)
                ->whereIn('id', $grantedIds)
                ->orderByDesc('is_default')
                ->get());

            $tenant->setRelation('primaryDatabase', $tenant->primaryDatabase());
        }

        return view('tenant.dashboard', [
            'tenant' => $tenant,
            'primaryDatabase' => $tenant?->getRelation('primaryDatabase'),
            'accessibleOperationalDatabaseCount' => $tenant === null ? 0 : $tenant->getRelation('databases')->count(),
            'selectedOperationalDatabase' => $this->selectedOperationalDatabase($tenant, $selectedId),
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
        $primaryColor = TenantSetting::query()->where('key', 'primary_color')->value('value');

        return view('tenant.settings', [
            'tenant' => tenant(),
            'settings' => TenantSetting::query()->orderBy('key')->get(),
            'primaryColor' => is_string($primaryColor)
                && preg_match('/^#[0-9A-Fa-f]{6}$/', $primaryColor) === 1
                    ? $primaryColor
                    : tenant_primary_color(),
        ]);
    }

    /**
     * Persist the tenant's appearance settings (`primary_color`). The value is
     * validated to a `#rrggbb` hex colour here and re-validated again by the
     * `tenant_primary_color()` helper before it reaches the page's CSS.
     */
    public function updateSettings(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'primary_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        TenantSetting::query()->updateOrCreate(
            ['key' => 'primary_color'],
            ['value' => $validated['primary_color']]
        );

        return redirect()
            ->route('tenant.settings')
            ->with('status', 'Appearance settings saved.');
    }

    /**
     * The operational database currently selected, resolved against the tenant's own
     * databases only.
     */
    private function selectedOperationalDatabase(?Tenant $tenant, ?string $ulid): ?TenantDatabase
    {
        if ($tenant === null || $ulid === null || $ulid === '') {
            return null;
        }

        return $tenant->getRelation('databases')
            ->firstWhere('id', $ulid);
    }
}
