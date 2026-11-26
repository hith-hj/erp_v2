<?php

declare(strict_types=1);

namespace App\Services\Materials;

use App\Models\Operational\Material;
use App\Models\Operational\StockBalance;
use App\Models\Operational\StockMovement;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Brick\Math\BigDecimal;

final class MaterialInventory
{
    public function distribution(User $actor, Material $material): array
    {
        app(OperationalAccess::class)->authorize($actor, 'inventories.view');

        $balances = StockBalance::query()
            ->join('inventories', 'inventories.id', '=', 'stock_balances.inventory_id')
            ->whereNull('inventories.deleted_at')
            ->where('stock_balances.material_id', $material->id)
            ->orderBy('inventories.name')->orderBy('inventories.id')
            ->get(['stock_balances.quantity', 'stock_balances.inventory_id', 'inventories.name as inventory_name', 'inventories.is_active as inventory_active']);

        $total = BigDecimal::zero();
        foreach ($balances as $balance) {
            $total = $total->plus($balance->quantity);
        }

        return ['balances' => $balances, 'totalOnHand' => (string) $total->strippedOfTrailingZeros()];
    }

    public function movements(User $actor, Material $material): array
    {
        app(OperationalAccess::class)->authorize($actor, 'stock.view');

        $movements = StockMovement::query()
            ->with(['inventory', 'destination', 'defaultUnit'])
            ->leftJoin('trade_lines as trade_line', 'trade_line.stock_movement_id', '=', 'stock_movements.id')
            ->leftJoin('trade_documents as trade', 'trade.id', '=', 'trade_line.trade_document_id')
            ->leftJoin('trade_return_lines as return_line', 'return_line.stock_movement_id', '=', 'stock_movements.id')
            ->leftJoin('trade_lines as returned_line', 'returned_line.id', '=', 'return_line.trade_line_id')
            ->leftJoin('trade_documents as returned_trade', 'returned_trade.id', '=', 'returned_line.trade_document_id')
            ->leftJoin('production_lines as production', 'production.stock_movement_id', '=', 'stock_movements.id')
            ->leftJoin('production_lines as reversed_production', 'reversed_production.reversal_movement_id', '=', 'stock_movements.id')
            ->where('stock_movements.material_id', $material->id)
            ->orderByDesc('stock_movements.created_at')->orderByDesc('stock_movements.id')
            ->paginate(25, [
                'stock_movements.*', 'trade.kind as trade_kind', 'returned_trade.kind as returned_trade_kind',
                'production.id as production_line_id', 'reversed_production.id as reversed_production_line_id',
            ])->appends('tab', 'movements');

        return compact('movements');
    }
}
