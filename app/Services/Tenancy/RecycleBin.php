<?php

declare(strict_types=1);

namespace App\Services\Tenancy;

use App\Enums\ReferenceResource;
use App\Models\Operational as Models;
use App\Models\Primary\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;

final class RecycleBin
{
    public function resources(): array
    {
        $resources = [];
        foreach (ReferenceResource::cases() as $resource) {
            $resources[$resource->value] = [$resource->model(), $resource->label(), $resource->value, 'name', true];
        }

        return $resources + [
            'materials' => [Models\Material::class, __('Materials'), 'materials', 'name', true],
            'inventories' => [Models\Inventory::class, __('Inventories'), 'inventories', 'name', true],
            'cashiers' => [Models\Cashier::class, __('Cashiers'), 'cashiers', 'name', true],
            'assignments' => [Models\StockBalance::class, __('Inventory assignments'), 'inventories', 'id', true],
            'documents' => [Models\TradeDocument::class, __('Purchases and sales'), 'documents', 'reference', false],
            'recipes' => [Models\ManufacturingRecipe::class, __('Recipes'), 'manufacturing', 'name', false],
            'production' => [Models\ProductionRun::class, __('Production'), 'manufacturing', 'reference', false],
            'budgets' => [Models\BudgetReport::class, __('Financial position'), 'budgets', 'id', false],
        ];
    }

    public function authorize(User $actor, string $resource, bool $write = false): array
    {
        $definition = $this->resources()[$resource] ?? abort(404);
        $ability = $write && $resource === 'assignments' ? 'inventories.assign' : $definition[2].($write ? '.update' : '.view');
        app(OperationalAccess::class)->authorize($actor, $ability);
        Gate::forUser($actor->fresh())->authorize('access-archived-data');

        return $definition;
    }

    public function records(User $actor, string $resource, string $search): LengthAwarePaginator
    {
        [$model, , , $column] = $this->authorize($actor, $resource);

        return $model::onlyTrashed()
            ->when($resource === 'assignments', fn ($query) => $query->with(['material', 'inventory']))
            ->when($search !== '', fn ($query) => $query->where($column, 'like', '%'.$search.'%'))
            ->orderByDesc('deleted_at')->orderByDesc('id')->paginate(25)->withQueryString();
    }

    public function restore(User $actor, string $resource, string $id, int $version): void
    {
        app(\App\Actions\Tenancy\RestoreArchivedRecord::class)->handle($actor, $resource, $id, $version);
    }

    public function restorationDependencies(Models\OperationalModel $record): array
    {
        return match (true) {
            $record instanceof Models\Material => [[Models\Material::class, $record->parent_id]],
            $record instanceof Models\Cashier => [[Models\Currency::class, $record->currency_id]],
            $record instanceof Models\StockBalance => [[Models\Material::class, $record->material_id], [Models\Inventory::class, $record->inventory_id]],
            default => [],
        };
    }

    public function blockedRecords(iterable $records): array
    {
        $required = [];
        $byRecord = [];
        foreach ($records as $record) {
            foreach ($this->restorationDependencies($record) as [$model, $id]) {
                if ($id === null) {
                    continue;
                }
                $required[$model][$id] = $id;
                $byRecord[$record->getKey()][] = [$model, $id];
            }
        }
        $available = [];
        foreach ($required as $model => $ids) {
            $available[$model] = array_fill_keys($model::query()->whereKey(array_values($ids))->pluck('id')->all(), true);
        }
        $blocked = [];
        foreach ($byRecord as $recordId => $dependencies) {
            foreach ($dependencies as [$model, $id]) {
                if (! isset($available[$model][$id])) {
                    $blocked[$recordId] = true;
                    break;
                }
            }
        }

        return $blocked;
    }
}
