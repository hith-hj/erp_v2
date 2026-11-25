<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant\Api;

use App\Services\Finance\TradeDocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SalesCatalogueController
{
    public function __invoke(Request $request, TradeDocumentService $service): JsonResponse
    {
        $filters = $request->validate(['inventory_id' => ['nullable', 'ulid'], 'search' => ['nullable', 'string', 'max:100']]);
        $data = $service->form($request->user('tenant'), null, [...$filters, 'kind' => 'sale']);

        return response()->json(\Illuminate\Support\Arr::only($data, ['partners', 'inventories', 'currencies', 'materials', 'materialUnits', 'availability', 'priceCards', 'inventoryId']))
            ->header('Cache-Control', 'private, no-store');
    }
}
