<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Actions\Tenants\ChangeTenantStatus;
use App\Actions\Tenants\ProvisionTenant;
use App\DTO\CreateTenantDTO;
use App\Enums\DatabaseDriver;
use App\Enums\DatabaseStatus;
use App\Enums\DatabaseType;
use App\Enums\PlanLimit;
use App\Enums\TenantStatus;
use App\Exceptions\PlanException;
use App\Exceptions\TenantException;
use App\Http\Controllers\Controller;
use App\Models\Central\Plan;
use App\Models\Central\Tenant;
use App\Services\Tenancy\TenantHandoff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Central tenant management (Step 11.3 / Spec §13, §24).
 *
 * Controllers stay thin: the provisioning pipeline lives in the Phase 9
 * actions (`CreateTenant` + `DatabaseProvisioner`).
 */
final class TenantController extends Controller
{
    public function index(): View
    {
        return view('central.tenants.index', [
            'tenants' => Tenant::query()
                ->withCount('domains')
                ->withCount('databases')
                ->orderByDesc('created_at')
                ->paginate(20),
            'plans' => Plan::query()->assignable()->orderBy('name')->get(),
        ]);
    }

    public function show(string $tenant): View
    {
        $tenant = Tenant::query()->findOrFail($tenant);

        $subscription = $tenant->currentSubscription();

        $plan = $subscription?->plan;

        $operationalDatabases = $tenant->databases()
            ->where('type', DatabaseType::OPERATIONAL)
            ->where('status', DatabaseStatus::ACTIVE)
            ->get();

        return view('central.tenants.show', [
            'tenant' => $tenant,
            'subscription' => $subscription,
            'plan' => $plan,
            // The effective ceilings, resolved from the subscription: a
            // per-tenant override wins over the template, so the view must not
            // read the template's limits directly or it would under-report what
            // the tenant is actually allowed.
            'maxOperationalDatabases' => $subscription?->effectiveLimits()[PlanLimit::MAX_OPERATIONAL_DATABASES->value] ?? $plan?->limit(PlanLimit::MAX_OPERATIONAL_DATABASES),
            'maxTotalSizeMb' => $subscription?->effectiveLimits()[PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB->value] ?? $plan?->limit(PlanLimit::MAX_TOTAL_DATABASE_SIZE_MB),
            'domains' => $tenant->domains()->orderByDesc('is_primary')->get(),
            'databases' => $tenant->databases()->orderBy('type')->orderBy('name')->get(),
            // Central visibility of plan usage (Spec §35).
            'usedDatabaseCount' => $operationalDatabases->count(),
            'usedSizeBytes' => (int) $operationalDatabases->sum('size_bytes'),
        ]);
    }

    /**
     * Provision a brand-new tenant (Spec §20, Step 11.3).
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'domain' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'string', 'email', 'max:255'],
            'admin_password' => ['required', 'string', 'min:8', 'max:255'],
            'plan' => ['nullable', 'string', 'max:64'],
            'driver' => ['nullable', Rule::enum(DatabaseDriver::class)],
            // The subscription's term rides along with the tenant: a contract
            // that starts in six months should not have to be edited in
            // afterwards to stop looking like a perpetual subscription.
            'plan_starts_at' => ['nullable', 'date_format:Y-m-d'],
            'plan_ends_at' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:plan_starts_at'],
        ]);

        $plan = $this->resolvePlan($validated['plan'] ?? null);

        $driver = $validated['driver'] ?? DatabaseDriver::SQLITE->value;

        $dto = new CreateTenantDTO(
            tenantName: $validated['name'],
            // The host is normalized exactly like tenant identification will
            // normalize it later, so the new domain matches immediately.
            domain: normalize_host($validated['domain']),
            adminEmail: $validated['admin_email'],
            adminPassword: $validated['admin_password'],
            planId: (string) $plan->id,
            primaryDriver: $driver,
            operationalDriver: $driver,
            planStartsAt: $validated['plan_starts_at'] ?? null,
            planEndsAt: $validated['plan_ends_at'] ?? null,
        );

        try {
            $tenant = app(ProvisionTenant::class)->handle($dto);
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages([
                // A plan rule (retired, missing, no system default) is the
                // operator's own input and its message is the actionable part;
                // anything else is a genuine failure to report as such.
                'provisioning' => $e instanceof PlanException
                    ? $e->getMessage()
                    : 'Tenant provisioning failed. Please contact an administrator.',
            ]);
        }

        return redirect()
            ->route('central.tenants.show', $tenant)
            ->with('status', 'Tenant "'.$tenant->name.'" provisioned.');
    }

    /**
     * Suspend a tenant: it stops authenticating and stops being enterable.
     *
     * Its subscription is deliberately untouched — see
     * {@see ChangeTenantStatus} for why that boundary is
     * the one that matters now that billing lives on its own row.
     */
    public function suspend(string $tenant): RedirectResponse
    {
        return $this->changeStatus($tenant, TenantStatus::SUSPENDED);
    }

    /**
     * Bring a suspended (or provisioner-abandoned) tenant back.
     */
    public function activate(string $tenant): RedirectResponse
    {
        return $this->changeStatus($tenant, TenantStatus::ACTIVE);
    }

    /**
     * Mint a short-lived handoff into this tenant and redirect the browser to
     * the tenant's own host (Step 14.1 / Spec §17).
     *
     * The central request never touches TenantContext — it only issues a
     * single-use, auditable token and hands the browser across, where the
     * ordinary tenant flow resolves the tenant again from the host.
     */
    public function handoff(Request $request, string $tenant): RedirectResponse
    {
        $tenant = Tenant::query()->findOrFail($tenant);

        $redirect = redirect()->route('central.tenants.show', $tenant);

        if (! $tenant->canAuthenticate()) {
            return $redirect->with('error', 'Only active tenants can be entered.');
        }

        try {
            $issued = app(TenantHandoff::class)->issue($tenant, $request->user('central'));
        } catch (TenantException $e) {
            return $redirect->with('error', $e->getMessage());
        }

        return redirect()->away($issued['url']);
    }

    /**
     * Move a tenant to `$status`, explaining a refusal rather than 500-ing.
     */
    private function changeStatus(string $tenant, TenantStatus $status): RedirectResponse
    {
        $tenant = Tenant::query()->findOrFail($tenant);

        $back = redirect()->route('central.tenants.show', $tenant);

        try {
            app(ChangeTenantStatus::class)->handle($tenant, $status);
        } catch (TenantException $e) {
            return $back->with('error', $e->getMessage());
        }

        return $back->with('status', $status === TenantStatus::SUSPENDED
            ? 'Tenant "'.$tenant->name.'" suspended. Its subscription and term are untouched.'
            : 'Tenant "'.$tenant->name.'" is active again.');
    }

    /**
     * Resolve the plan to assign: an explicit choice, else the seeded
     * system-default plan.
     */
    private function resolvePlan(?string $planId): Plan
    {
        $plan = $planId === null
            ? Plan::query()->systemDefault()->first()
            : Plan::query()->find($planId);

        if ($plan === null) {
            throw ValidationException::withMessages([
                'plan' => 'No plan is available to provision this tenant.',
            ]);
        }

        return $plan;
    }
}
