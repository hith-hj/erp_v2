<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Actions\Tenants\ChangeTenantStatus;
use App\Actions\Tenants\IssueTenantHandoff;
use App\Actions\Tenants\ProvisionTenant;
use App\Enums\TenantStatus;
use App\Exceptions\PlanException;
use App\Exceptions\TenantException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Central\StoreTenantRequest;
use App\Http\Requests\Central\TenantDomainRequest;
use App\Models\Central\Tenant;
use App\Services\Tenants\TenantPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Central tenant management (Step 11.3 / Spec §13, §24).
 *
 * Every write is an action and every read is a presenter, so this class is only
 * the seam between HTTP and the domain: it names the route to return to and
 * decides how a domain refusal is worded for a human.
 */
final class TenantController extends Controller
{
    public function __construct(
        private TenantPresenter $presenter,
    ) {}

    public function index(): View
    {
        $query = Tenant::query()->withCount(['domains', 'databases']);
        $perPage = \App\Support\TableQuery::apply($query, request(), ['name'], ['name', 'status', 'created_at']);

        return view('central.tenants.index', [
            'tenants' => $query->paginate($perPage)->withQueryString(),
            'plans' => $this->presenter->assignablePlans(),
        ]);
    }

    public function show(Tenant $tenant): View
    {
        return view('central.tenants.show', $this->presenter->overview($tenant));
    }

    public function operationalDriver(Request $request, Tenant $tenant, \App\Actions\Tenants\SetOperationalDatabaseDriver $change): RedirectResponse
    {
        $data = $request->validate(['operational_database_driver' => ['required', \Illuminate\Validation\Rule::enum(\App\Enums\DatabaseDriver::class)]]);
        $change->handle($request->user('central'), $tenant, \App\Enums\DatabaseDriver::from($data['operational_database_driver']));

        return redirect()->route('central.tenants.show', $tenant)->with('status', __('tenant-driver.saved'));
    }

    public function domainAvailability(TenantDomainRequest $request): JsonResponse
    {
        return response()->json([
            'domain' => $request->validated('domain'),
            'available' => true,
        ])->header('Cache-Control', 'no-store');
    }

    /**
     * Provision a brand-new tenant (Spec §20, Step 11.3).
     */
    public function store(StoreTenantRequest $request, ProvisionTenant $provision): RedirectResponse
    {
        try {
            $tenant = $provision->handle($request->toDto());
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
            ->with('status', __('Tenant ":name" provisioned.', ['name' => $tenant->name]));
    }

    /**
     * Suspend a tenant: it stops authenticating and stops being enterable.
     *
     * Its subscription is deliberately untouched — see
     * {@see ChangeTenantStatus} for why that boundary is the one that matters
     * now that billing lives on its own row.
     */
    public function suspend(Tenant $tenant, ChangeTenantStatus $changeStatus): RedirectResponse
    {
        return $this->changeStatus($tenant, TenantStatus::SUSPENDED, $changeStatus);
    }

    /**
     * Bring a suspended (or provisioner-abandoned) tenant back.
     */
    public function activate(Tenant $tenant, ChangeTenantStatus $changeStatus): RedirectResponse
    {
        return $this->changeStatus($tenant, TenantStatus::ACTIVE, $changeStatus);
    }

    /**
     * Mint a short-lived handoff into this tenant and redirect the browser to
     * the tenant's own host (Step 14.1 / Spec §17).
     */
    public function handoff(Request $request, Tenant $tenant, IssueTenantHandoff $issue): RedirectResponse
    {
        $redirect = redirect()->route('central.tenants.show', $tenant);

        try {
            $url = $issue->handle($tenant, $request->user('central'));
        } catch (TenantException $e) {
            return $redirect->with('error', $e->getMessage());
        }

        return redirect()->away($url);
    }

    /**
     * Move a tenant to `$status`, explaining a refusal rather than 500-ing.
     */
    private function changeStatus(
        Tenant $tenant,
        TenantStatus $status,
        ChangeTenantStatus $changeStatus,
    ): RedirectResponse {
        $back = redirect()->route('central.tenants.show', $tenant);

        try {
            $changeStatus->handle($tenant, $status);
        } catch (TenantException $e) {
            return $back->with('error', $e->getMessage());
        }

        return $back->with('status', $status === TenantStatus::SUSPENDED
            ? __('Tenant ":name" suspended. Its subscription and term are untouched.', ['name' => $tenant->name])
            : __('Tenant ":name" is active again.', ['name' => $tenant->name]));
    }
}
