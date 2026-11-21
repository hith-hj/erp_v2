<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Models\Operational\Currency;
use App\Models\Operational\Inventory;
use App\Models\Operational\Material;
use App\Models\Operational\MaterialUnit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

final class CustomerCatalogue
{
    public const PRICE_PATTERN = '/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,8})?$/D';

    public function defaults(bool $lock = false): array
    {
        $inventory = Inventory::query()->where('is_active', true)->where('default_slot', 1);
        $currency = Currency::query()->where('default_slot', 1);

        return [
            'inventory' => ($lock ? $inventory->sharedLock() : $inventory)->first(),
            'currency' => ($lock ? $currency->sharedLock() : $currency)->first(),
        ];
    }

    public function products(?Currency $currency, ?string $search): LengthAwarePaginator
    {
        return Material::query()->where('is_active', true)
            ->withWhereHas('unitMappings', fn (Builder|HasMany $query) => $this->priced($query, $currency?->id)->with('unit')->orderByDesc('default_slot')->orderBy('id'))
            ->when(filled($search), fn (Builder $query) => $query->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')->orderBy('id')->paginate(25, ['id', 'name'])->withQueryString()
            ->through(fn (Material $material) => [
                'id' => $material->id, 'name' => $material->name,
                'default_unit_id' => $material->unitMappings->firstWhere('default_slot', 1)?->unit_id,
                'units' => $material->unitMappings->map(fn (MaterialUnit $mapping) => [
                    'id' => $mapping->unit_id, 'name' => $mapping->unit->name,
                    'code' => $mapping->unit->code, 'unit_price' => $mapping->customer_unit_price,
                ])->values(),
            ]);
    }

    public function orderUnit(string $material, ?string $unit, Currency $currency, int|string $index): MaterialUnit
    {
        $mapping = $this->priced(MaterialUnit::query(), $currency->id)
            ->where('material_id', $material)
            ->whereHas('material', fn ($query) => $query->where('is_active', true))
            ->when($unit === null, fn ($query) => $query->where('default_slot', 1), fn ($query) => $query->where('unit_id', $unit))
            ->sharedLock()->first();
        if ($mapping === null) {
            throw ValidationException::withMessages(['lines.'.$index.'.unit_id' => __('Select a unit with a customer price for this product.')]);
        }

        return $mapping;
    }

    private function priced(Builder|HasMany $query, ?string $currency): Builder|HasMany
    {
        return $query->whereNotNull('customer_price_currency_id')->where('customer_price_currency_id', $currency)
            ->whereNotNull('customer_unit_price')->whereHas('unit')->whereHas('defaultUnit');
    }
}
