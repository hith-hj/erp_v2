<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant\Api;

use App\Enums\ReferenceResource;
use App\Models\Operational;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AdminCatalogueController
{
    private const RESOURCES = [
        'materials' => [Operational\Material::class, 'materials.view', ['name', 'description', 'parent_id', 'type', 'is_active']],
        'price-cards' => [Operational\MaterialPriceCard::class, 'material-prices.view', ['material_id', 'name', 'price', 'currency_id', 'unit_id', 'is_active']],
        'material-units' => [Operational\MaterialUnit::class, 'units.view', ['material_id', 'unit_id', 'default_unit_id', 'rate_to_default', 'default_slot']],
        'inventories' => [Operational\Inventory::class, 'inventories.view', ['name', 'is_active', 'default_slot']],
        'stock-balances' => [Operational\StockBalance::class, 'inventories.view', ['inventory_id', 'material_id', 'quantity']],
        'stock-movements' => [Operational\StockMovement::class, 'stock.view', ['inventory_id', 'destination_id', 'material_id', 'kind', 'quantity', 'default_unit_id', 'reason']],
        'cashiers' => [Operational\Cashier::class, 'cashiers.view', ['name', 'currency_id', 'is_active']],
        'cash-postings' => [Operational\CashPosting::class, 'cash-postings.view', ['cashier_id', 'destination_id', 'currency_id', 'kind', 'amount']],
        'recipes' => [Operational\ManufacturingRecipe::class, 'manufacturing.view', ['name', 'material_id', 'unit_id', 'output_quantity']],
        'production-runs' => [Operational\ProductionRun::class, 'manufacturing.view', ['recipe_id', 'inventory_id', 'currency_id', 'quantity', 'total_cost', 'status', 'reference', 'note']],
        'budgets' => [Operational\BudgetReport::class, 'budgets.view', ['cutoff', 'currency_id', 'inputs', 'report']],
        'currencies' => [Operational\Currency::class, 'currencies.view', ['name', 'code', 'rate_to_default']],
        'partners' => [Operational\Partner::class, 'partners.view', ['name', 'code', 'is_active']],
    ];

    public function show(Request $request, string $resource, ?string $record = null): JsonResponse
    {
        $reference = ReferenceResource::tryFrom($resource);
        $definition = self::RESOURCES[$resource] ?? match (true) {
            $reference !== null => [$reference->model(), $resource.'.view', $reference->hasCode() ? ['name', 'code'] : ['name']],
            default => abort(404),
        };
        [$model, $ability, $fields] = $definition;
        $actor = $request->user('tenant');
        app(OperationalAccess::class)->authorize($actor, $ability);
        if ($resource === 'material-units') {
            app(OperationalAccess::class)->authorize($actor, 'materials.view');
        }
        $query = $model::query();
        $fields = ['id', ...$fields, 'created_at', 'updated_at'];
        $data = $record === null
            ? $query->orderByDesc('id')->paginate(25, $fields)
            : ['data' => $query->findOrFail($record, $fields)];

        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }
}
