<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Models\Operational\Inventory;
use App\Models\Operational\Material;
use App\Models\Operational\MaterialUnit;
use App\Models\Operational\StockBalance;
use App\Models\Operational\StockMovement;
use App\Models\Primary\User;
use App\Services\Inventory\InventoryRules;
use App\Services\Tenancy\OperationalAccess;
use Brick\Math\BigDecimal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class PostStockMovement
{
    public function handle(User $actor, array $input, ?string $reverseId = null): StockMovement
    {
        $rules = $reverseId === null ? InventoryRules::movement() : [
            'reason' => ['required', 'string', 'max:500'],
            'request_key' => InventoryRules::movement()['request_key'],
        ];
        $data = Validator::make($input, $rules)->validate();
        $ability = $reverseId === null ? $data['kind'] : 'reverse';
        app(OperationalAccess::class)->authorize($actor, 'stock.'.$ability);
        $fingerprint = hash('sha256', json_encode([$actor->id, $reverseId, $data], JSON_THROW_ON_ERROR));
        try {
            return StockMovement::transactional(function () use ($actor, $data, $reverseId, $fingerprint): StockMovement {
                $original = $reverseId === null ? null : StockMovement::query()->findOrFail($reverseId);
                if ($original !== null && \App\Models\Operational\ProductionLine::query()->where(fn ($query) => $query->where('stock_movement_id', $original->id)->orWhere('reversal_movement_id', $original->id))->exists()) {
                    throw ValidationException::withMessages(['record' => __('Production stock must be reversed through its production run.')]);
                }
                if ($original !== null && (\App\Models\Operational\TradeLine::query()->where('stock_movement_id', $original->id)->exists()
                    || \App\Models\Operational\TradeReturnLine::query()->where('stock_movement_id', $original->id)->exists())) {
                    throw ValidationException::withMessages(['record' => __('Document stock must be corrected through the document workflow.')]);
                }
                $materialId = $original?->material_id ?? $data['material_id'];
                // Every movement/configuration for a material takes this same lock first.
                // It also serializes creation of its initially absent balance rows.
                $material = Material::query()->lockForUpdate()->findOrFail($materialId);
                if ($existing = StockMovement::query()->where('request_key', $data['request_key'])->lockForUpdate()->first()) {
                    return $this->retry($existing, $fingerprint);
                }
                if (! $material->is_active) {
                    throw ValidationException::withMessages(['material_id' => __('Select an active material.')]);
                }
                if ($original !== null && ($original->kind === 'reversal' || StockMovement::query()->where('reverses_id', $original->id)->exists())) {
                    throw ValidationException::withMessages(['record' => __('This movement cannot be reversed again.')]);
                }
                $inventoryId = $original?->inventory_id ?? $data['inventory_id'];
                $destinationId = $original?->destination_id ?? ($data['destination_id'] ?? null);
                $inventoryIds = array_values(array_filter([$inventoryId, $destinationId]));
                $inventories = Inventory::query()->whereKey($inventoryIds)->orderBy('id')->lockForUpdate()->get();
                if ($inventories->count() !== count($inventoryIds) || $inventories->contains(fn ($inventory) => ! $inventory->is_active)) {
                    throw ValidationException::withMessages(['inventory_id' => __('Select active inventories in this database.')]);
                }
                if ($original === null) {
                    $mapping = MaterialUnit::query()->where('material_id', $materialId)->where('unit_id', $data['unit_id'])->first();
                    if ($mapping === null) {
                        throw ValidationException::withMessages(['unit_id' => __('Configure this unit for the material before posting stock.')]);
                    }
                    $entered = BigDecimal::of($data['quantity'])->strippedOfTrailingZeros();
                    $quantity = $entered->multipliedBy($mapping->rate_to_default)->strippedOfTrailingZeros();
                    $unitId = $mapping->unit_id;
                    $defaultUnitId = $mapping->default_unit_id;
                    $rate = $mapping->rate_to_default;
                    $kind = $data['kind'];
                } else {
                    $entered = BigDecimal::of($original->entered_quantity);
                    $quantity = BigDecimal::of($original->quantity);
                    $unitId = $original->unit_id;
                    $defaultUnitId = $original->default_unit_id;
                    $rate = $original->conversion_rate;
                    $kind = $original->kind;
                }
                $delta = $kind === 'receipt' ? $quantity : $quantity->negated();
                if ($original !== null) {
                    $delta = $delta->negated();
                }
                $this->adjust($actor, $inventoryId, $materialId, $delta);
                if ($kind === 'transfer') {
                    $this->adjust($actor, $destinationId, $materialId, $delta->negated());
                }

                return StockMovement::create([
                    'inventory_id' => $inventoryId, 'destination_id' => $destinationId,
                    'material_id' => $materialId, 'unit_id' => $unitId, 'default_unit_id' => $defaultUnitId,
                    'kind' => $original === null ? $kind : 'reversal', 'entered_quantity' => (string) $entered,
                    'conversion_rate' => $rate, 'quantity' => (string) $quantity,
                    'reason' => $data['reason'], 'request_key' => $data['request_key'], 'fingerprint' => $fingerprint,
                    'reverses_id' => $original?->id, 'created_by_user_id' => $actor->id,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            $existing = StockMovement::query()->where('request_key', $data['request_key'])->first();
            if ($existing !== null) {
                return $this->retry($existing, $fingerprint);
            }
            throw ValidationException::withMessages(['record' => __('Stock changed. Reload and try again.')]);
        }
    }

    private function retry(StockMovement $existing, string $fingerprint): StockMovement
    {
        if (! hash_equals($existing->fingerprint, $fingerprint)) {
            throw ValidationException::withMessages(['request_key' => __('This request key was already used with different stock data.')]);
        }

        return $existing;
    }

    private function adjust(User $actor, string $inventoryId, string $materialId, BigDecimal $delta): void
    {
        $balance = StockBalance::withTrashed()->where('inventory_id', $inventoryId)->where('material_id', $materialId)->lockForUpdate()->first()
            ?? new StockBalance(['inventory_id' => $inventoryId, 'material_id' => $materialId, 'quantity' => '0']);
        app(\App\Services\Tenancy\ArchivedDataAccess::class)->authorize($actor, $balance);
        $quantity = BigDecimal::of($balance->quantity)->plus($delta)->strippedOfTrailingZeros();
        if ($quantity->isNegative()) {
            throw ValidationException::withMessages(['quantity' => __('Insufficient stock. Negative stock is not allowed.')]);
        }
        if ($quantity->isGreaterThanOrEqualTo('1000000000000000000000000') || $quantity->getScale() > 16) {
            throw ValidationException::withMessages(['quantity' => __('The normalized quantity exceeds supported precision.')]);
        }
        if (! $balance->exists) {
            $balance->created_by_user_id = $actor->id;
        }
        $balance->deleted_at = null;
        $balance->quantity = (string) $quantity;
        $balance->save();
    }
}
