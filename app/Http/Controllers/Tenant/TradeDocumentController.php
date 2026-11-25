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

    public function form(TradeRequest $request): View|\Illuminate\Http\JsonResponse
    {
        $filters = $request->validated();
        if (! $request->expectsJson()) {
            $filters = array_replace($filters, array_filter($request->session()->getOldInput(), fn ($key) => in_array($key, ['kind', 'inventory_id'], true), ARRAY_FILTER_USE_KEY));
        }
        $data = $this->service->form($request->user('tenant'), $request->route('document'), $filters);
        if ($request->expectsJson()) {
            return response()->json(['materials' => $data['materials'], 'materialUnits' => $data['materialUnits'], 'availability' => $data['availability'], 'priceCards' => $data['priceCards']])
                ->header('Cache-Control', 'private, no-store');
        }

        return view('tenant.documents.form', $data);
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
        $operation = $request->route('tradeAbility');
        $id = $this->service->mutate($request->user('tenant'), $operation, $request->route('document'), $request->validated());

        return ($id === null ? redirect()->route('tenant.documents.index') : redirect()->route('tenant.documents.show', $id))
            ->with('status', __(match ($operation) {
                'create', 'update' => 'Invoice draft saved.',
                'save' => 'Invoice posted. Inventory and the partner balance were updated.',
                default => 'Document operation completed.',
            }));
    }
}
