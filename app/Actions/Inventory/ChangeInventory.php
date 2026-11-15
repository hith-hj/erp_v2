<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Models\Operational\Inventory;
use App\Models\Operational\StockBalance;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Validation\ValidationException;

final class ChangeInventory
{
    public function handle(User $actor, string $id, string $operation, int $version): void
    {
        abort_unless(in_array($operation, ['set-default', 'delete'], true), 404);
        app(OperationalAccess::class)->authorize($actor, 'inventories.'.$operation);
        Inventory::transactional(function () use ($id, $operation, $version): void {
            $inventories = Inventory::query()->orderBy('id')->lockForUpdate()->get();
            $record = $inventories->firstWhere('id', $id) ?? abort(404);
            if ($operation === 'set-default') {
                if (! $record->is_active) {
                    throw ValidationException::withMessages(['record' => __('Select an active inventory.')]);
                }
                $record->saveWithVersion($version);
                foreach ($inventories as $inventory) {
                    if ($inventory->is_default && $inventory->id !== $id) {
                        $inventory->default_slot = null;
                        $inventory->save();
                    }
                }
                $record->default_slot = 1;
                $record->save();
            } else {
                app(\App\Services\Finance\TradeReferenceGuard::class)->archive($record);
                app(\App\Services\Manufacturing\ManufacturingReferenceGuard::class)->archive($record);
                if ($record->is_default || StockBalance::withTrashed()->where('inventory_id', $id)->where('quantity', '!=', '0')->exists()
                    || \App\Models\Operational\StockMovement::query()->where(fn ($query) => $query->where('inventory_id', $id)->orWhere('destination_id', $id))->exists()) {
                    throw ValidationException::withMessages(['record' => __('Default inventories and inventories with stock cannot be archived.')]);
                }
                $record->saveWithVersion($version);
                $record->delete();
            }
        });
    }
}
