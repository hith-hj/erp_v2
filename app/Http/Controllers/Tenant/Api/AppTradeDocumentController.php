<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant\Api;

use App\Actions\Finance\PostAppSale;
use App\Enums\AppChannel;
use App\Models\Operational\TradeDocument;
use App\Models\Operational\TradeLine;
use App\Services\Finance\TradeDocumentAccess;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AppTradeDocumentController
{
    private const FIELDS = ['id', 'source', 'kind', 'status', 'reference', 'note', 'partner_id', 'inventory_id', 'currency_id',
        'currency_code', 'currency_rate', 'recorded_discount', 'total', 'created_by_user_id', 'created_at', 'updated_at'];

    private const LINE_FIELDS = ['id', 'material_id', 'unit_id', 'default_unit_id', 'quantity', 'normalized_quantity', 'unit_price', 'total'];

    public function index(Request $request): JsonResponse
    {
        $request->validate(['source' => ['nullable', \Illuminate\Validation\Rule::in(['system', 'sales-app', 'customer-request', 'unknown'])]]);
        $query = $this->visibleDocuments($request)->when($request->input('source'), fn ($q, $source) => $q->where('source', $source));

        return $this->json($query->orderByDesc('id')->paginate(25, self::FIELDS));
    }

    public function show(Request $request, string $document): JsonResponse
    {
        $record = $this->visibleDocuments($request)->findOrFail($document, self::FIELDS);

        return $this->json(['data' => $this->detail($record)]);
    }

    public function store(Request $request, PostAppSale $sales): JsonResponse
    {
        $actor = $request->user('tenant');
        $input = $request->only('partner_id', 'inventory_id', 'currency_id', 'reference', 'note', 'request_key', 'lines');
        $input['kind'] = 'sale';
        $document = $sales->handle($actor, $input);

        return $this->json(['data' => $this->detail($document)], 201);
    }

    private function visibleDocuments(Request $request): Builder
    {
        $app = AppChannel::from($request->route('app'));
        $actor = $request->user('tenant');
        app(OperationalAccess::class)->authorize($actor, 'documents.view');
        $query = TradeDocument::query();
        if ($app === AppChannel::ADMIN) {
            return app(TradeDocumentAccess::class)->scope($query, $actor);
        }
        app(TradeDocumentAccess::class)->authorizeKind($actor, 'sale', 'view');

        return $query->where('kind', 'sale')->where('created_by_user_id', $actor->id);
    }

    private function detail(TradeDocument $document): array
    {
        return $document->only(self::FIELDS) + [
            'lines' => TradeLine::query()->where('trade_document_id', $document->id)->orderBy('id')->get(self::LINE_FIELDS),
        ];
    }

    private function json(mixed $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
