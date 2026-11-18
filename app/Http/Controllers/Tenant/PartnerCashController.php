<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\PartnerCashRequest;
use App\Services\Partners\PartnerFinanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class PartnerCashController extends Controller
{
    public function create(PartnerCashRequest $request, PartnerFinanceService $service): View
    {
        $input = array_replace($request->validated(), array_intersect_key($request->old(), array_flip(['partner_id', 'cashier_id'])));

        return view('tenant.partners.cash-form', $service->form($request->user('tenant'), $input));
    }

    public function store(PartnerCashRequest $request, PartnerFinanceService $service): RedirectResponse
    {
        $entry = $service->post($request->user('tenant'), $request->validated(), $request->route('entry'));

        return redirect()->route('tenant.partners.show', ['record' => $entry->partner_id, 'section' => 'partner-ledger'])
            ->with('status', __('Partner cash entry saved.'));
    }
}
