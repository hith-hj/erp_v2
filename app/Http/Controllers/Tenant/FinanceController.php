<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\FinanceIndexRequest;
use App\Http\Requests\Tenant\FinanceOperationRequest;
use App\Http\Requests\Tenant\FinanceRecordRequest;
use App\Services\Finance\FinanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class FinanceController extends Controller
{
    public function __construct(private FinanceService $service) {}

    public function index(FinanceIndexRequest $request): View|RedirectResponse
    {
        if ($request->route('financeResource') === 'accounts') {
            $id = $request->validated('material_id');

            return $id === null ? redirect()->route('tenant.materials.index')
                : redirect()->to(route('tenant.materials.show', ['material' => $id, 'tab' => 'costs']));
        }

        return view('tenant.finance.index', $this->service->index($request->user('tenant'), $request->route('financeResource'), $request->validated()));
    }

    public function form(FinanceIndexRequest $request): View|RedirectResponse
    {
        if ($request->route('financeResource') === 'accounts' && $request->route('record') === null && ! $request->validated('material_id')) {
            return redirect()->route('tenant.materials.index');
        }

        return view('tenant.finance.form', $this->service->form($request->user('tenant'), $request->route('financeResource'), $request->route('record'), $request->validated()));
    }

    public function show(FinanceIndexRequest $request): View
    {
        return view('tenant.finance.cashier', $this->service->cashier($request->user('tenant'), $request->route('record'), $request->validated()));
    }

    public function save(FinanceRecordRequest $request): RedirectResponse
    {
        $record = $this->service->save($request->user('tenant'), $request->route('financeResource'), $request->validated(), $request->route('record'));

        return ($request->route('financeResource') === 'accounts'
            ? redirect()->to(route('tenant.materials.show', ['material' => $record->material_id, 'tab' => 'costs']))
            : redirect()->route('tenant.cashiers.index'))->with('status', __('Record saved.'));
    }

    public function change(FinanceOperationRequest $request): RedirectResponse
    {
        $materialId = $this->service->change($request->user('tenant'), $request->route('financeResource'), $request->route('record'), $request->route('financeAbility'), (int) $request->validated('version'));

        return ($materialId !== null
            ? redirect()->to(route('tenant.materials.show', ['material' => $materialId, 'tab' => 'costs']))
            : redirect()->route('tenant.cashiers.index'))->with('status', __('Record saved.'));
    }
}
