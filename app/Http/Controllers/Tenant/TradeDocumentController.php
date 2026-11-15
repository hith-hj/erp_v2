<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\TradeRequest;
use App\Services\Finance\TradeDocumentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class TradeDocumentController extends Controller
{
    public function __construct(private TradeDocumentService $service) {}

    public function index(TradeRequest $request): View
    {
        return view('tenant.documents.index', $this->service->index($request->user('tenant'), $request->validated()));
    }

    public function form(TradeRequest $request): View
    {
        return view('tenant.documents.form', $this->service->form($request->user('tenant'), $request->route('document'), $request->validated()));
    }

    public function show(TradeRequest $request): View
    {
        return view('tenant.documents.show', $this->service->show($request->user('tenant'), $request->route('document')));
    }

    public function export(TradeRequest $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        return $this->service->export($request->user('tenant'), $request->validated());
    }

    public function mutate(TradeRequest $request): RedirectResponse
    {
        $id = $this->service->mutate($request->user('tenant'), $request->route('tradeAbility'), $request->route('document'), $request->validated());

        return ($id === null ? redirect()->route('tenant.documents.index') : redirect()->route('tenant.documents.show', $id))
            ->with('status', __('Document operation completed.'));
    }
}
