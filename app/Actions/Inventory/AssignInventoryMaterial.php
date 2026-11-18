<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Models\Operational\Inventory;
use App\Models\Operational\Material;
use App\Models\Operational\StockBalance;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

final class AssignInventoryMaterial
{
    public function handle(User $actor, string $inventoryId, string $materialId, bool $remove = false): void
    {
        app(OperationalAccess::class)->authorize($actor, 'inventories.assign');
        Inventory::transactional(function () use ($actor, $inventoryId, $materialId, $remove): void {
            $material = Material::query()->lockForUpdate()->findOrFail($materialId);
            $inventory = Inventory::query()->lockForUpdate()->findOrFail($inventoryId);
            if (! $inventory->is_active || ! $material->is_active) {
                throw ValidationException::withMessages(['material_id' => __('Select active inventory and material records.')]);
            }
            $balance = StockBalance::withTrashed()->where('inventory_id', $inventoryId)->where('material_id', $materialId)->lockForUpdate()->first();
            if ($remove) {
                if ($balance !== null && ! $balance->trashed()) {
                    if (! BigDecimal::of($balance->quantity)->isZero()) {
                        throw ValidationException::withMessages(['record' => __('Only materials with zero stock can be removed from an inventory.')]);
                    }
                    $balance->delete();
                }
            } elseif ($balance === null) {
                $balance = new StockBalance(['inventory_id' => $inventoryId, 'material_id' => $materialId, 'quantity' => '0']);
                $balance->created_by_user_id = $actor->id;
                $balance->save();
            } elseif ($balance->trashed()) {
                app(\App\Services\Tenancy\ArchivedDataAccess::class)->authorize($actor, $balance);
                $balance->restore();
            }
        });
    }
}
