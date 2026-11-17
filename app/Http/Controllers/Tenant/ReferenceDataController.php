<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Enums\ReferenceResource;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\ArchiveReferenceRequest;
use App\Http\Requests\Tenant\CurrencyOperationRequest;
use App\Http\Requests\Tenant\ReferenceDataRequest;
use App\Services\ReferenceData\ReferenceDataService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ReferenceDataController extends Controller
{
    public function __construct(private ReferenceDataService $service) {}

    public function index(\App\Http\Requests\Tenant\ReferenceIndexRequest $request): View
    {
        $resource = $this->resource($request);

        $records = $this->service->paginate($request->user('tenant'), $resource, $request->validated());
        $partnerSummaries = $resource === ReferenceResource::PARTNERS && tenant_can('partner-finance.view')
            ? app(\App\Services\Partners\PartnerFinanceService::class)->summaries($request->user('tenant'), $records->pluck('id')->all()) : null;

        return view('tenant.reference-data.index', [
            'resource' => $resource,
            'records' => $records, 'partnerSummaries' => $partnerSummaries,
            ...$this->service->formData($request->user('tenant'), $resource, 'view'),
        ]);
    }

    public function create(Request $request): View
    {
        $resource = $this->resource($request);

        return view('tenant.reference-data.form', [
            'resource' => $resource, 'record' => null,
            ...$this->service->formData($request->user('tenant'), $resource, 'create'),
        ]);
    }

    public function show(\App\Http\Requests\Tenant\ReferenceShowRequest $request, string $record): View
    {
        $resource = $this->resource($request);

        return view('tenant.reference-data.show', [
            'partnerFinance' => $resource === ReferenceResource::PARTNERS && tenant_can('partner-finance.view')
                ? app(\App\Services\Partners\PartnerFinanceService::class)->show($request->user('tenant'), $record, $request->validated()) : null,
            'resource' => $resource,
            'record' => $this->service->find($request->user('tenant'), $resource, $record),
            'currencies' => $resource === ReferenceResource::CURRENCIES ? $this->service->currencies($request->user('tenant')) : collect(),
            'unitMaterials' => $resource === ReferenceResource::UNITS && \Illuminate\Support\Facades\Gate::forUser($request->user('tenant')->fresh())->allows('materials.view')
                ? $this->service->unitMaterials($request->user('tenant'), $record) : null,
        ]);
    }

    public function batch(Request $request): View
    {
        $resource = $this->resource($request);
        $data = $request->validate(['count' => ['nullable', 'integer', 'min:1', 'max:25']]);

        return view('tenant.reference-data.batch', [
            'resource' => $resource, 'count' => (int) ($data['count'] ?? 3),
            ...$this->service->formData($request->user('tenant'), $resource, 'create'),
        ]);
    }

    public function batchStore(\App\Http\Requests\Tenant\BatchReferenceRequest $request): RedirectResponse
    {
        $this->service->createBatch($request->user('tenant'), $request->resource(), $request->validated('rows'));

        return redirect()->route('tenant.'.$request->resource()->value.'.index')->with('status', __('Records created.'));
    }

    public function edit(Request $request, string $record): View
    {
        $resource = $this->resource($request);

        return view('tenant.reference-data.form', [
            'resource' => $resource,
            'record' => $this->service->find($request->user('tenant'), $resource, $record, 'update'),
            ...$this->service->formData($request->user('tenant'), $resource, 'update'),
        ]);
    }

    public function store(ReferenceDataRequest $request): RedirectResponse
    {
        $resource = $request->resource();
        $record = $this->service->save($request->user('tenant'), $resource, $request->validated());

        return redirect()->route('tenant.'.$resource->value.'.show', $record->id)->with('status', __('Record created.'));
    }

    public function update(ReferenceDataRequest $request, string $record): RedirectResponse
    {
        $resource = $request->resource();
        $this->service->save($request->user('tenant'), $resource, $request->validated(), $record);

        return redirect()->route('tenant.'.$resource->value.'.show', $record)->with('status', __('Record updated.'));
    }

    public function destroy(ArchiveReferenceRequest $request, string $record): RedirectResponse
    {
        $resource = $this->resource($request);
        $this->service->archive($request->user('tenant'), $resource, $record, (int) $request->validated('version'));

        return redirect()->route('tenant.'.$resource->value.'.index')->with('status', __('Record archived.'));
    }

    public function currency(CurrencyOperationRequest $request, string $record): RedirectResponse
    {
        if ($request->route('currencyOperation') === 'change-rate') {
            $this->service->changeRate($request->user('tenant'), $record, $request->validated());
        } else {
            $this->service->setDefault($request->user('tenant'), $record, $request->validated());
        }

        return redirect()->route('tenant.currencies.show', $record)->with('status', __('Record updated.'));
    }

    private function resource(Request $request): ReferenceResource
    {
        return ReferenceResource::from((string) $request->route('referenceResource'));
    }
}
