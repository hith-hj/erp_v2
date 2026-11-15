<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\CashIndexRequest;
use App\Http\Requests\Tenant\CashPostingRequest;
use App\Services\Finance\CashService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class CashPostingController extends Controller
{
    public function __construct(private CashService $service) {}

    public function index(CashIndexRequest $request): RedirectResponse
    {
        $id = $request->validated('cashier_id');

        return $id === null ? redirect()->route('tenant.cashiers.index')
            : redirect()->route('tenant.cashiers.show', ['record' => $id, 'section' => 'history']);
    }

    public function create(CashIndexRequest $request): View
    {
        return view('tenant.cash-postings.create', $this->service->form($request->user('tenant'), $request->validated()));
    }

    public function store(CashPostingRequest $request): RedirectResponse
    {
        $posted = $this->service->post($request->user('tenant'), $request->validated(), $request->route('posting'));

        return redirect()->route('tenant.cashiers.show', ['record' => $posted->cashier_id, 'section' => 'history'])->with('status', __('Cash posting saved.'));
    }
}
