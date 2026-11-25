<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant\Api;

use App\Actions\Finance\CreateTradeDraft;
use App\Enums\AppChannel;
use App\Models\Operational\TradeDocument;
use App\Models\Operational\TradeLine;
use App\Services\Finance\TradeDocumentAccess;
use App\Services\Tenancy\CustomerAppAccess;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AppTradeDocumentController
{
    private const FIELDS = ['id', 'kind', 'status', 'reference', 'note', 'partner_id', 'inventory_id', 'currency_id',
        'currency_code', 'currency_rate', 'recorded_discount', 'total', 'created_by_user_id', 'created_at', 'updated_at'];

    private const LINE_FIELDS = ['id', 'material_id', 'unit_id', 'default_unit_id', 'quantity', 'normalized_quantity', 'unit_price', 'total'];

    public function index(Request $request): JsonResponse
    {
        $query = $this->visibleDocuments($request);

        return $this->json($query->orderByDesc('id')->paginate(25, $this->fields($request)));
    }

    public function show(Request $request, string $document): JsonResponse
    {
        $record = $this->visibleDocuments($request)->findOrFail($document, $this->fields($request));

        return $this->json(['data' => $this->detail($record, $request)]);
    }

    public function store(Request $request, CreateTradeDraft $drafts): JsonResponse
    {
        $app = AppChannel::from($request->route('app'));
        $actor = $request->user('tenant');
        $input = $request->only('partner_id', 'inventory_id', 'currency_id', 'reference', 'note', 'request_key', 'lines');
        $input['kind'] = 'sale';
        $document = $app === AppChannel::CUSTOMERS
            ? $drafts->createForCustomer($actor, $input)
            : $drafts->handle($actor, $input);

        return $this->json(['data' => $this->detail($document, $request)], 201);
    }

    private function visibleDocuments(Request $request): Builder
    {
        $app = AppChannel::from($request->route('app'));
        $actor = $request->user('tenant');
        app(OperationalAccess::class)->authorize($actor, $app === AppChannel::CUSTOMERS ? 'customer-app.view' : 'documents.view');
        $query = TradeDocument::query();
        if ($app === AppChannel::ADMIN) {
            return app(TradeDocumentAccess::class)->scope($query, $actor);
        }
        if ($app === AppChannel::SALES) {
            app(TradeDocumentAccess::class)->authorizeKind($actor, 'sale', 'view');
        } else {
            $partnerId = app(CustomerAppAccess::class)->partnerId($actor, operationalDatabase()?->id) ?? abort(403);
            $query->where('partner_id', $partnerId);
        }

        return $query->where('kind', 'sale')->where('created_by_user_id', $actor->id);
    }

    private function fields(Request $request): array
    {
        return $request->route('app') === AppChannel::CUSTOMERS->value
            ? ['id', 'kind', 'status', 'reference', 'note', 'partner_id', 'inventory_id', 'created_by_user_id', 'created_at', 'updated_at'] : self::FIELDS;
    }

    private function detail(TradeDocument $document, Request $request): array
    {
        return $document->only($this->fields($request)) + [
            'lines' => TradeLine::query()->where('trade_document_id', $document->id)->orderBy('id')->get($request->route('app') === AppChannel::CUSTOMERS->value ? ['id', 'material_id', 'unit_id', 'default_unit_id', 'quantity', 'normalized_quantity'] : self::LINE_FIELDS),
        ];
    }

    private function json(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
