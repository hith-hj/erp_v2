<?php

declare(strict_types=1);

namespace App\Services\Manufacturing;

use App\Actions\Manufacturing\ChangeProduction;
use App\Actions\Manufacturing\CreateManufacturingRecipe;
use App\Actions\Manufacturing\CreateProductionDraft;
use App\Models\Operational\Currency;
use App\Models\Operational\Inventory;
use App\Models\Operational\ManufacturingRecipe;
use App\Models\Operational\Material;
use App\Models\Operational\MaterialUnit;
use App\Models\Operational\ProductionRun;
use App\Models\Operational\StockBalance;
use App\Models\Operational\Unit;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;

final class ManufacturingService
{
    public function index(User $actor, array $filters): array
    {
        app(OperationalAccess::class)->authorize($actor, 'manufacturing.view');

        $tab = $filters['tab'] ?? (isset($filters['recipes_page']) ? 'recipes' : 'runs');
        $filters = array_intersect_key($filters, array_flip($tab === 'runs' ? ['search', 'status'] : ['search']));
        if ($tab === 'recipes') {
            $records = ManufacturingRecipe::query()->with(['material', 'unit'])
                ->when(filled($filters['search'] ?? null), function (Builder $query) use ($filters): void {
                    $pattern = '%'.$filters['search'].'%';
                    $query->where(fn ($match) => $match->where('name', 'like', $pattern)
                        ->orWhereHas('material', fn ($material) => $material->where('name', 'like', $pattern)));
                })
                ->orderBy('name')->orderBy('id')->paginate(25, ['*'], 'recipes_page');
        } else {
            $records = $this->filteredRuns($filters)->orderByDesc('id')->paginate(25);
        }

        return ['tab' => $tab, 'filters' => $filters, 'records' => $records->appends(['tab' => $tab, ...$filters])];
    }

    public function form(User $actor, bool $recipe): array
    {
        app(OperationalAccess::class)->authorize($actor, $recipe ? 'manufacturing.create-recipe' : 'manufacturing.create');
        $materials = Material::query()->where('is_active', true)->orderBy('name')->limit(100)->pluck('name', 'id');
        $units = Unit::query()->orderBy('name')->limit(100)->pluck('name', 'id');
        $materialUnits = MaterialUnit::query()->join('units', 'units.id', '=', 'material_units.unit_id')->whereNull('units.deleted_at')
            ->whereIn('material_id', $materials->keys())->orderBy('units.name')->get(['material_units.*', 'units.name'])
            ->groupBy('material_id')->map(fn ($rows) => $rows->map(fn ($row) => ['id' => $row->unit_id, 'name' => $row->name, 'default' => $row->default_slot === 1])->values());

        return compact('recipe', 'materials', 'units', 'materialUnits') + [
            'inventories' => Inventory::query()->where('is_active', true)->orderBy('name')->limit(100)->pluck('name', 'id'),
            'currencies' => Currency::query()->orderBy('name')->limit(100)->pluck('name', 'id'),
            'recipes' => ManufacturingRecipe::query()->with('unit')->orderBy('name')->limit(100)->get()->mapWithKeys(fn ($r) => [$r->id => $r->name.' · '.display_decimal($r->output_quantity).' '.$r->unit->name]),
        ];
    }

    public function show(User $actor, string $id): array
    {
        app(OperationalAccess::class)->authorize($actor, 'manufacturing.view');
        $run = ProductionRun::query()->with('recipe')->findOrFail($id);

        $lines = $run->lines()->with(['material', 'inventory', 'unit'])->get();
        $shortages = [];
        if ($run->status === 'draft') {
            $consumption = $lines->where('kind', 'consumption');
            $available = StockBalance::query()->whereIn('material_id', $consumption->pluck('material_id'))
                ->whereIn('inventory_id', $consumption->pluck('inventory_id'))->get()
                ->keyBy(fn ($balance) => $balance->inventory_id.'|'.$balance->material_id);
            $units = Unit::withTrashed()->whereKey($consumption->pluck('default_unit_id')->unique()->all())->pluck('code', 'id');
            foreach ($consumption->groupBy(fn ($line) => $line->inventory_id.'|'.$line->material_id) as $key => $group) {
                $required = $group->reduce(fn (BigDecimal $total, $line) => $total->plus($line->normalized_quantity), BigDecimal::zero());
                $balance = BigDecimal::of($available[$key]->quantity ?? '0');
                if ($balance->isLessThan($required)) {
                    $line = $group->first();
                    $shortages[] = ['material' => $line->material->name, 'inventory' => $line->inventory->name,
                        'unit' => $units[$line->default_unit_id] ?? '', 'required' => (string) $required, 'available' => (string) $balance];
                }
            }
        }

        return compact('run', 'lines', 'shortages');
    }

    public function recipe(User $actor, string $id): array
    {
        app(OperationalAccess::class)->authorize($actor, 'manufacturing.view');
        $recipe = ManufacturingRecipe::query()->with(['material', 'unit'])->findOrFail($id);
        $components = $recipe->components()->join('materials', 'materials.id', '=', 'manufacturing_components.material_id')
            ->join('inventories', 'inventories.id', '=', 'manufacturing_components.inventory_id')
            ->join('units', 'units.id', '=', 'manufacturing_components.unit_id')->join('currencies', 'currencies.id', '=', 'manufacturing_components.currency_id')
            ->select('manufacturing_components.*', 'materials.name as material_name', 'inventories.name as inventory_name', 'units.name as unit_name', 'currencies.code as currency_code')->get();

        return compact('recipe', 'components');
    }

    public function createRecipe(User $actor, array $input): ManufacturingRecipe
    {
        return app(CreateManufacturingRecipe::class)->handle($actor, $input);
    }

    public function export(User $actor, array $filters): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        app(OperationalAccess::class)->authorize($actor, 'manufacturing.export');

        return response()->streamDownload(function () use ($filters): void {
            $stream = fopen('php://output', 'wb');
            fputcsv($stream, ['ID', 'Reference', 'Recipe', 'Quantity', 'Currency', 'Total cost', 'Unit cost', 'Status'], ',', '"', '');
            $this->filteredRuns($filters)->chunkById(200, function ($runs) use ($stream): void {
                foreach ($runs as $run) {
                    $values = [$run->id, $run->reference ?? '', $run->recipe->name, $run->quantity, $run->currency_code, $run->total_cost, $run->unit_cost, $run->status];
                    $values = array_map(fn ($value) => preg_match('/^[\s]*[=+@-]/u', $value) ? "'".$value : $value, $values);
                    fputcsv($stream, $values, ',', '"', '');
                }
            });
            fclose($stream);
        }, 'production.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function create(User $actor, array $input): ProductionRun
    {
        return app(CreateProductionDraft::class)->handle($actor, $input);
    }

    public function change(User $actor, string $id, string $operation, array $input): ProductionRun
    {
        return app(ChangeProduction::class)->handle($actor, $id, $operation, $input);
    }

    public function archiveRecipe(User $actor, string $id, int $version): void
    {
        app(\App\Actions\Manufacturing\ArchiveManufacturingRecipe::class)->handle($actor, $id, $version);
    }

    private function filteredRuns(array $filters): Builder
    {
        return ProductionRun::query()->with('recipe')
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when(filled($filters['search'] ?? null), function (Builder $query) use ($filters): void {
                $pattern = '%'.$filters['search'].'%';
                $query->where(fn ($match) => $match->where('reference', 'like', $pattern)
                    ->orWhereHas('recipe', fn ($recipe) => $recipe->where('name', 'like', $pattern)));
            });
    }
}
