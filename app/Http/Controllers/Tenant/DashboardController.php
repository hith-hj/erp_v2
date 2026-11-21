<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Settings\UpdateAppearanceSetting;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\DashboardSearchRequest;
use App\Http\Requests\Tenant\UpdateAppearanceRequest;
use App\Models\Primary\TenantSetting;
use App\Services\Tenants\DashboardSearch;
use App\Services\Tenants\TenantContextPresenter;
use App\Support\MoneyDisplay;
use App\Support\WorkspaceTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Tenant dashboard, profile and settings (Step 11.4).
 *
 * The landing page reads only primary/central data and stays reachable without
 * an operational database. Explicit record searches run through the operational
 * middleware and recheck each resource's read permission in DashboardSearch.
 */
final class DashboardController extends Controller
{
    /**
     * The appearance setting this screen manages.
     */
    private const PRIMARY_COLOR = 'primary_color';

    public function __construct(
        private TenantContextPresenter $presenter,
    ) {}

    public function index(Request $request): View
    {
        return view('tenant.dashboard', $this->presenter->dashboard($request));
    }

    public function search(DashboardSearchRequest $request, DashboardSearch $search): View|JsonResponse
    {
        $groups = $search->search($request->user('tenant'), $request->validated('search'));
        if ($request->expectsJson()) {
            return response()->json(['html' => view('tenant.partials.dashboard-search-results', ['searchGroups' => $groups])->render()])
                ->header('Cache-Control', 'private, no-store');
        }

        return view('tenant.dashboard', $this->presenter->dashboard($request) + [
            'searchTerm' => $request->validated('search'),
            'searchGroups' => $groups,
        ]);
    }

    public function profile(Request $request, \App\Services\Plans\PlanResolver $resolver): View
    {
        $tenant = tenant();
        $user = $request->user('tenant');

        return view('tenant.profile', [
            'tenant' => $tenant,
            'user' => $user,
            'effectivePlan' => $tenant && $user?->hasRole('admin') ? $resolver->resolve($tenant) : null,
        ]);
    }

    public function settings(): View
    {
        $stored = TenantSetting::query()->where('key', self::PRIMARY_COLOR)->value('value');

        return view('tenant.settings', [
            'tenant' => tenant(),
            'moneyDecimalPlaces' => MoneyDisplay::precision(),
            'workspaceTimezone' => WorkspaceTime::zone(),
            'defaultLocale' => TenantSetting::query()->where('key', 'default_locale')->value('value') === 'ar' ? 'ar' : 'en',
            // A stored value is re-validated on the way out: a hand-edited row
            // must never reach the page's CSS.
            'primaryColor' => is_string($stored) && preg_match('/^#[0-9A-Fa-f]{6}$/', $stored) === 1
                ? $stored
                : tenant_primary_color(),
        ]);
    }

    /**
     * Persist the tenant's appearance settings (`primary_color`).
     */
    public function updateSettings(
        UpdateAppearanceRequest $request,
        UpdateAppearanceSetting $update,
    ): RedirectResponse {
        $update->handle($request->user('tenant'), self::PRIMARY_COLOR, $request->primaryColor());

        return redirect()
            ->route('tenant.settings')
            ->with('status', __('Appearance settings saved.'));
    }

    public function updateMoneySettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            MoneyDisplay::SETTING => ['required', 'integer', 'between:0,'.MoneyDisplay::MAX_PLACES],
        ]);

        TenantSetting::query()->updateOrCreate(
            ['key' => MoneyDisplay::SETTING],
            ['value' => (string) (int) $data[MoneyDisplay::SETTING]],
        );

        return redirect()->route('tenant.settings')->with('status', __('Money display settings saved.'));
    }

    public function updateRegionalSettings(Request $request): RedirectResponse
    {
        $settings = $request->validate([
            'default_locale' => ['required', 'in:en,ar'],
            'timezone' => ['required', 'string', 'timezone:all'],
        ]);
        TenantSetting::query()->getConnection()->transaction(function () use ($settings): void {
            foreach ($settings as $key => $value) {
                TenantSetting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
            }
        });

        return redirect()->route('tenant.settings')->with('status', __('Regional settings saved.'));
    }
}
