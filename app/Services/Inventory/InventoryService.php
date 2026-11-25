<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Actions\Inventory\AssignInventoryMaterial;
use App\Actions\Inventory\ChangeInventory;
use App\Actions\Inventory\SaveInventory;
use App\Models\Operational\Inventory;
use App\Models\Operational\Material;
use App\Models\Operational\StockBalance;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use App\Support\TableQuery;
use Illuminate\Http\Request;

final class InventoryService
{
    public function index(User $actor, array $filters): array
    {
        $ability = \Illuminate\Support\Facades\Gate::forUser($actor->fresh())->allows('inventories.view') ? 'inventories.view' : 'stock.view';
        app(OperationalAccess::class)->authorize($actor, $ability);
        $query = Inventory::query();
        $perPage = TableQuery::apply($query, new Request($filters), ['name'], ['name', 'created_at']);

        return ['inventories' => $query->paginate($perPage)->withQueryString()];
    }

    public function form(User $actor, ?string $id = null): array
    {
        app(OperationalAccess::class)->authorize($actor, 'inventories.'.($id === null ? 'create' : 'update'));

        return ['inventory' => $id === null ? null : Inventory::query()->findOrFail($id)];
    }

    public function show(User $actor, string $id, array $filters): array
    {
        if (($filters['tab'] ?? null) === 'statistics') {
            return app(InventoryStatistics::class)->show($actor, $id, $filters);
        }
        $canViewBalances = \Illuminate\Support\Facades\Gate::forUser($actor->fresh())->allows('inventories.view');
        $tab = $filters['tab'] ?? ($canViewBalances ? 'balances' : 'movements');
        app(OperationalAccess::class)->authorize($actor, $tab === 'balances' ? 'inventories.view' : 'stock.view');
        $inventory = Inventory::query()->findOrFail($id);
        if ($tab === 'movements') {
            return ['inventory' => $inventory, 'tab' => $tab, 'balances' => null, 'materials' => collect()]
                + app(StockService::class)->index($actor, array_replace($filters, ['inventory_id' => $id]));
        }
        $query = StockBalance::query()->where('inventory_id', $id)->with(['material.defaultUnitMapping.defaultUnit']);
        if (! empty($filters['search'])) {
            $query->whereHas('material', fn ($query) => $query->where('name', 'like', '%'.$filters['search'].'%'));
        }

        return [
            'inventory' => $inventory,
            'tab' => $tab,
            'balances' => $query->orderBy('material_id')->paginate((int) ($filters['per_page'] ?? 25))->withQueryString(),
            'materials' => \Illuminate\Support\Facades\Gate::forUser($actor->fresh())->allows('inventories.assign')
                ? Material::query()->where('is_active', true)->when(! empty($filters['search']), fn ($query) => $query->where('name', 'like', '%'.$filters['search'].'%'))->orderBy('name')->limit(50)->get(['id', 'name'])
                : collect(),
        ];
    }

    public function save(User $actor, array $data, ?string $id = null): Inventory
    {
        return app(SaveInventory::class)->handle($actor, $data, $id);
    }

    public function change(User $actor, string $id, string $operation, int $version): void
    {
        app(ChangeInventory::class)->handle($actor, $id, $operation, $version);
    }

    public function assign(User $actor, string $id, string $material, bool $remove = false): void
    {
        app(AssignInventoryMaterial::class)->handle($actor, $id, $material, $remove);
    }
}
