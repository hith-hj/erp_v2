<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Actions\Inventory\PostStockMovement;
use App\Models\Operational\Inventory;
use App\Models\Operational\Material;
use App\Models\Operational\MaterialUnit;
use App\Models\Operational\StockBalance;
use App\Models\Operational\StockMovement;
use App\Models\Operational\Unit;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;

final class StockService
{
    public function index(User $actor, array $filters): array
    {
        app(OperationalAccess::class)->authorize($actor, 'stock.view');
        $query = StockMovement::query()->with(['material', 'inventory', 'destination', 'unit', 'defaultUnit', 'reversal']);
        if (! empty($filters['inventory_id'])) {
            $query->where(fn ($query) => $query->where('inventory_id', $filters['inventory_id'])->orWhere('destination_id', $filters['inventory_id']));
        }
        if (! empty($filters['material_id'])) {
            $query->where('material_id', $filters['material_id']);
        }
        if (! empty($filters['search'])) {
            $query->where('reason', 'like', '%'.$filters['search'].'%');
        }

        return ['movements' => $query->orderByDesc('id')->paginate((int) ($filters['per_page'] ?? 25))->withQueryString()];
    }

    public function form(User $actor, array $filters): array
    {
        $kind = $filters['kind'] ?? 'receipt';
        app(OperationalAccess::class)->authorize($actor, 'stock.'.$kind);
        $contextInventory = empty($filters['inventory_id']) ? null : Inventory::query()->where('is_active', true)->findOrFail($filters['inventory_id']);
        $materials = Material::query()->where('is_active', true)
            ->when(! empty($filters['search']), fn ($query) => $query->where('name', 'like', '%'.$filters['search'].'%'))
            ->orderBy('name')->limit(50)->get(['id', 'name']);
        $selected = empty($filters['material_id']) ? null : Material::query()->where('is_active', true)->findOrFail($filters['material_id']);
        if ($selected !== null && ! $materials->contains('id', $selected->id)) {
            $materials->push($selected);
        }
        $unitIds = $selected === null ? [] : MaterialUnit::query()->where('material_id', $selected->id)->pluck('unit_id');
        $inventories = Inventory::query()->where('is_active', true)->orderBy('name')->get();
        $available = $selected === null ? [] : StockBalance::query()->where('material_id', $selected->id)
            ->whereIn('inventory_id', $contextInventory ? [$contextInventory->id] : $inventories->modelKeys())
            ->pluck('quantity', 'inventory_id')->map(fn ($quantity) => display_decimal($quantity))->all();
        $defaultUnit = $selected?->defaultUnitMapping?->defaultUnit?->code;

        return [
            'kind' => $kind, 'materials' => $materials, 'selectedMaterial' => $selected,
            'contextInventory' => $contextInventory,
            'inventories' => $inventories, 'available' => $available, 'defaultUnit' => $defaultUnit,
            'units' => Unit::query()->whereKey($unitIds)->orderBy('name')->get(),
        ];
    }

    public function post(User $actor, array $data): StockMovement
    {
        return app(PostStockMovement::class)->handle($actor, $data);
    }

    public function reverse(User $actor, string $id, array $data): StockMovement
    {
        return app(PostStockMovement::class)->handle($actor, $data, $id);
    }
}
