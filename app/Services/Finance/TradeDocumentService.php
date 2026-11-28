<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Actions\Finance\ApproveTradeDocument;
use App\Actions\Finance\CreateTradeDraft;
use App\Actions\Finance\ReturnTradeMaterials;
use App\Actions\Finance\SaveTradeDocument;
use App\Actions\Finance\SettleTradeBill;
use App\Models\Operational\TradeDocument;
use App\Models\Operational\TradeReturn;
use App\Models\Operational\TradeSettlement;
use App\Models\Primary\User;
use App\Support\WorkspaceTime;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

final class TradeDocumentService
{
    public function create(User $actor, array $data): TradeDocument
    {
        return app(CreateTradeDraft::class)->handle($actor, $data);
    }

    public function save(User $actor, string $id, int $version): TradeDocument
    {
        return app(SaveTradeDocument::class)->handle($actor, $id, $version);
    }

    public function pay(User $actor, string $id, array $data): TradeSettlement
    {
        return app(SettleTradeBill::class)->handle($actor, $id, $data);
    }

    public function approve(User $actor, string $id, string $operation, int $version): TradeDocument
    {
        return app(ApproveTradeDocument::class)->handle($actor, $id, $operation, $version);
    }

    public function returnMaterials(User $actor, string $id, array $data): TradeReturn
    {
        return app(ReturnTradeMaterials::class)->handle($actor, $id, $data);
    }

    public function refund(User $actor, string $id, string $returnId, array $data): TradeSettlement
    {
        return app(SettleTradeBill::class)->handle($actor, $id, $data, $returnId);
    }

    public function mutate(User $actor, string $operation, ?string $id, array $data): ?string
    {
        if ($operation === 'create') {
            return $this->create($actor, $data)->id;
        }
        abort_if($id === null, 404);
        match ($operation) {
            'update' => app(CreateTradeDraft::class)->handle($actor, $data, $id),
            'delete' => app(\App\Actions\Finance\DeleteTradeDraft::class)->handle($actor, $id, (int) ($data['version'] ?? 0)),
            'save' => $this->save($actor, $id, (int) ($data['version'] ?? 0)),
            'check', 'audit' => $this->approve($actor, $id, $operation, (int) ($data['version'] ?? 0)),
            'pay' => $this->pay($actor, $id, $data),
            'return' => $this->returnMaterials($actor, $id, $data),
            'apply-credit' => app(\App\Actions\Finance\ApplyTradeCredit::class)->handle($actor, $id, $data),
            'correct' => app(\App\Actions\Finance\ReverseTradeSettlement::class)->handle($actor, $id, $data),
            'refund' => $this->refund($actor, $id, $data['return_id'] ?? '', $data),
            default => abort(404),
        };

        return $operation === 'delete' ? null : $id;
    }

    public function index(User $actor, array $filters): array
    {
        app(\App\Services\Tenancy\OperationalAccess::class)->authorize($actor, 'documents.view');
        $filters = array_intersect_key($filters, array_flip(['kind', 'source', 'status', 'search', 'partner', 'from', 'to']));
        $documentKinds = app(TradeDocumentAccess::class)->kinds($actor);
        $records = $this->filteredDocuments($filters, $documentKinds)->with('partner:id,name')
            ->leftJoin('trade_bills', 'trade_bills.trade_document_id', '=', 'trade_documents.id')
            ->select('trade_documents.*', 'trade_bills.outstanding')->orderByDesc('trade_documents.id')->paginate(25)->appends($filters);

        return compact('records', 'filters', 'documentKinds');
    }

    public function form(User $actor, ?string $id, array $filters): array
    {
        app(\App\Services\Tenancy\OperationalAccess::class)->authorize($actor, $id === null ? 'documents.create' : 'documents.update');
        $record = $id === null ? null : TradeDocument::query()->where('status', 'draft')->findOrFail($id);
        $operation = $id === null ? 'create' : 'update';
        $documentKinds = app(TradeDocumentAccess::class)->kinds($actor, $operation);
        if ($record !== null) {
            app(TradeDocumentAccess::class)->authorizeKind($actor, $record->kind, $operation);
        }
        $kind = $filters['kind'] ?? $record?->kind ?? $documentKinds[0] ?? abort(403);
        app(TradeDocumentAccess::class)->authorizeKind($actor, $kind, $operation);
        $inventoryId = $filters['inventory_id'] ?? $record?->inventory_id
            ?? \App\Models\Operational\Inventory::query()->where('is_active', true)->orderBy('name')->value('id');
        if ($inventoryId !== null) {
            \App\Models\Operational\Inventory::query()->where('is_active', true)->findOrFail($inventoryId);
        }
        $lines = $record === null ? [] : \App\Models\Operational\TradeLine::query()->where('trade_document_id', $id)->get()->toArray();
        if ($record?->requires_pricing) {
            $lines = array_map(fn ($line) => array_replace($line, ['unit_price' => '']), $lines);
        }
        $choices = [];
        foreach (['partners' => \App\Models\Operational\Partner::class, 'inventories' => \App\Models\Operational\Inventory::class,
            'currencies' => \App\Models\Operational\Currency::class, 'materials' => \App\Models\Operational\Material::class, 'units' => \App\Models\Operational\Unit::class] as $key => $class) {
            $query = $class::query()->when($filters['search'] ?? null, fn ($q, $search) => $q->where('name', 'like', '%'.$search.'%'));
            if ($key === 'inventories') {
                $query->where('is_active', true);
            }
            if ($key === 'materials' && $kind === 'sale') {
                $query->where('is_active', true)->whereIn('id', \App\Models\Operational\StockBalance::query()->where('inventory_id', $inventoryId)
                    ->where('quantity', 'not like', '-%')->whereRaw('CAST(quantity AS DECIMAL(40,16)) > 0')->select('material_id'));
            }
            $choices[$key] = $query->orderBy('name')->limit(100)->pluck('name', 'id');
            $selected = match ($key) {
                'partners' => [$record?->partner_id], 'inventories' => [$record?->inventory_id], 'currencies' => [$record?->currency_id],
                'materials' => array_merge(array_column($lines, 'material_id'), array_column($filters['lines'] ?? [], 'material_id')),
                'units' => array_column($lines, 'unit_id'),
            };
            $choices[$key] = $choices[$key]->union($class::query()->whereKey(array_filter($selected))->pluck('name', 'id'));
        }

        $materialUnits = \App\Models\Operational\MaterialUnit::query()
            ->join('units', 'units.id', '=', 'material_units.unit_id')
            ->whereNull('units.deleted_at')->whereIn('material_id', $choices['materials']->keys())
            ->orderBy('units.name')->get(['material_units.material_id', 'material_units.unit_id', 'material_units.default_slot', 'material_units.rate_to_default', 'units.name', 'units.code'])
            ->groupBy('material_id')->map(fn ($mappings) => $mappings->map(fn ($mapping) => [
                'id' => $mapping->unit_id, 'name' => $mapping->name, 'code' => $mapping->code, 'rate' => $mapping->rate_to_default, 'default' => $mapping->default_slot === 1,
            ])->values());

        $availability = \App\Models\Operational\StockBalance::query()->where('inventory_id', $inventoryId)
            ->whereIn('material_id', \App\Models\Operational\Material::query()->where('is_active', true)->select('id'))
            ->whereIn('material_id', $choices['materials']->keys())->pluck('quantity', 'material_id');

        $priceCards = \Illuminate\Support\Facades\Gate::forUser($actor->fresh())->allows('material-prices.view')
            ? \App\Models\Operational\MaterialPriceCard::query()->where('is_active', true)->whereIn('material_id', $choices['materials']->keys())
                ->get(['id', 'material_id', 'unit_id', 'currency_id', 'name', 'price'])->groupBy('material_id') : collect();

        return [...$choices, 'priceCards' => $priceCards, 'materialUnits' => $materialUnits, 'availability' => $availability, 'kind' => $kind,
            'documentKinds' => $documentKinds, 'inventoryId' => $inventoryId, 'record' => $record, 'lines' => $lines];
    }

    public function show(User $actor, string $id): array
    {
        app(\App\Services\Tenancy\OperationalAccess::class)->authorize($actor, 'documents.view');
        $document = TradeDocument::query()->findOrFail($id);
        app(TradeDocumentAccess::class)->authorizeKind($actor, $document->kind, 'view');
        $lines = \App\Models\Operational\TradeLine::query()->where('trade_document_id', $id)
            ->join('materials', 'materials.id', '=', 'trade_lines.material_id')->join('units', 'units.id', '=', 'trade_lines.unit_id')->select('trade_lines.*', 'materials.name', 'units.code as unit_code')->get();
        $bill = \App\Models\Operational\TradeBill::query()->where('trade_document_id', $id)->first();
        $returnedQuantities = [];
        $returnedAmounts = [];
        foreach (\App\Models\Operational\TradeReturnLine::query()->whereIn('trade_line_id', $lines->pluck('id'))
            ->orderBy('id')->cursor(['trade_line_id', 'quantity', 'amount']) as $returnedLine) {
            $returnedQuantities[$returnedLine->trade_line_id] = \Brick\Math\BigDecimal::of($returnedQuantities[$returnedLine->trade_line_id] ?? '0')->plus($returnedLine->quantity);
            $returnedAmounts[$returnedLine->trade_line_id] = \Brick\Math\BigDecimal::of($returnedAmounts[$returnedLine->trade_line_id] ?? '0')->plus($returnedLine->amount);
        }
        foreach ($lines as $line) {
            $line->returned_quantity = (string) ($returnedQuantities[$line->id] ?? \Brick\Math\BigDecimal::zero());
            $line->returned_amount = (string) ($returnedAmounts[$line->id] ?? \Brick\Math\BigDecimal::zero());
            $line->remaining_quantity = (string) \Brick\Math\BigDecimal::of($line->quantity)->minus($line->returned_quantity);
        }
        $returns = TradeReturn::query()->where('trade_document_id', $id)->orderByDesc('id')->paginate(25, ['*'], 'returns_page');
        $settlements = TradeSettlement::query()->where('trade_bill_id', $bill?->id)->orderByDesc('id')->paginate(25, ['*'], 'payments_page');
        $billCurrency = \App\Models\Operational\Currency::query()->find($document->currency_id);
        $cashierRates = \App\Models\Operational\Cashier::query()->with('currency')->where('is_active', true)->orderBy('name')->limit(100)->get()->keyBy('id')->map(function ($cashier) use ($billCurrency, $document): array {
            $sameCurrency = $cashier->currency_id === $billCurrency?->id;
            try {
                $rate = $billCurrency === null ? null : ($sameCurrency ? '1.00000000' : app(DocumentAmounts::class)->suggestedRate($cashier->currency->rate_to_default, $billCurrency->rate_to_default));
            } catch (InvalidArgumentException) {
                $rate = null;
            }

            $code = $cashier->currency->code;

            return [
                'label' => $cashier->name.' · '.$code.' · '.($rate ?? __('Rate override required')).' '.$document->currency_code.'/'.$code,
                'code' => $code, 'rate' => $rate, 'sameCurrency' => $sameCurrency,
            ];
        });
        $cashiers = $cashierRates->map(fn (array $cashier): string => $cashier['label']);

        $credits = app(TradeCreditBalance::class)->forReturns($returns->getCollection());

        $partner = \App\Models\Operational\Partner::withTrashed()->findOrFail($document->partner_id);
        $inventory = \App\Models\Operational\Inventory::withTrashed()->findOrFail($document->inventory_id);
        app(\App\Services\Tenancy\ArchivedDataAccess::class)->authorize($actor, $partner);
        app(\App\Services\Tenancy\ArchivedDataAccess::class)->authorize($actor, $inventory);

        $applications = \App\Models\Operational\TradeCreditApplication::query()
            ->join('trade_bills', 'trade_bills.id', '=', 'trade_credit_applications.trade_bill_id')
            ->where(fn ($q) => $q->where('trade_bill_id', $bill?->id)->orWhereIn('trade_return_id', TradeReturn::query()->where('trade_document_id', $id)->select('id')))
            ->select('trade_credit_applications.*', 'trade_bills.trade_document_id as target_document_id')->orderByDesc('trade_credit_applications.id')->paginate(25, ['*'], 'credits_page');
        $reversed = \App\Models\Operational\TradeSettlementReversal::query()->whereIn('trade_settlement_id', $settlements->pluck('id'))->pluck('reason', 'trade_settlement_id');

        $customerRequestId = \App\Models\Operational\CustomerRequest::query()->where('trade_document_id', $id)->value('id');

        return compact('customerRequestId', 'document', 'lines', 'bill', 'returns', 'settlements', 'cashiers', 'cashierRates', 'credits', 'partner', 'inventory', 'applications', 'reversed');
    }

    public function export(User $actor, array $filters): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        app(\App\Services\Tenancy\OperationalAccess::class)->authorize($actor, 'documents.export');
        $query = $this->filteredDocuments($filters, app(TradeDocumentAccess::class)->kinds($actor, 'export'));

        return response()->streamDownload(function () use ($query): void {
            $stream = fopen('php://output', 'wb');
            fputcsv($stream, ['ID', 'Reference', 'Type', 'Source', 'Status', 'Currency', 'Original total', 'Created at'], ',', '"', '');
            $query->chunkById(200, function ($records) use ($stream): void {
                foreach ($records as $record) {
                    $values = [$record->id, $record->reference ?? '', $record->kind, $record->source, $record->status, $record->currency_code, $record->total, (string) $record->created_at];
                    $values = array_map(fn ($value) => preg_match('/^[\s]*[=+@-]/u', $value) ? "'".$value : $value, $values);
                    fputcsv($stream, $values, ',', '"', '');
                }
            });
            fclose($stream);
        }, 'trade-documents.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @param list<string> $documentKinds */
    private function filteredDocuments(array $filters, array $documentKinds): Builder
    {
        return TradeDocument::query()->whereIn('trade_documents.kind', $documentKinds)
            ->when($filters['kind'] ?? null, fn ($query, $kind) => $query->where('trade_documents.kind', $kind))
            ->when($filters['source'] ?? null, fn ($query, $source) => $query->where('trade_documents.source', $source))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('trade_documents.status', $status))
            ->when(filled($filters['search'] ?? null), fn ($query) => $query->where('trade_documents.reference', 'like', '%'.$filters['search'].'%'))
            ->when(filled($filters['partner'] ?? null), fn ($query) => $query->whereHas('partner', fn ($partner) => $partner->where('name', 'like', '%'.$filters['partner'].'%')))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->where('trade_documents.created_at', '>=', WorkspaceTime::start($from)))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->where('trade_documents.created_at', '<=', WorkspaceTime::end($to)));
    }
}
