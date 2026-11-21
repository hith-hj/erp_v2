<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant\Api;

use App\Services\Finance\CustomerCatalogue;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CustomerCatalogueController
{
    public function __invoke(Request $request, CustomerCatalogue $catalogue): JsonResponse
    {
        app(OperationalAccess::class)->authorize($request->user('tenant'), 'customer-app.view');
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100']]);
        ['inventory' => $inventory, 'currency' => $currency] = $catalogue->defaults();

        return response()->json([
            'defaults' => [
                'inventory' => $inventory?->only(['id', 'name']),
                'currency' => $currency?->only(['id', 'name', 'code']),
            ],
            'products' => $catalogue->products($currency, $data['search'] ?? null),
        ])->header('Cache-Control', 'private, no-store');
    }
}
