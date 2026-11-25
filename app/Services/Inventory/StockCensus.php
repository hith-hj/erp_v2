<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Operational\Inventory;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

final class StockCensus
{
    public function index(User $actor, array $input): array
    {
        app(OperationalAccess::class)->authorize($actor, 'inventories.view');
        $filters = Validator::make($input, [
            'search' => ['nullable', 'string', 'max:255'],
            'inventory_id' => ['nullable', 'ulid'],
            'quantity' => ['nullable', Rule::in(['all', 'nonzero', 'zero'])],
            'per_page' => ['nullable', Rule::in([15, 25, 50, 100])],
        ])->validate();
        if (! empty($filters['inventory_id'])) {
            Inventory::query()->findOrFail($filters['inventory_id']);
        }
        // Include unassigned pairs as zero; never add quantities with different units.
        $query = DB::connection('operational')->table('materials as m')
            ->crossJoin('inventories as i')
            ->leftJoin('stock_balances as b', function ($join): void {
                $join->on('b.material_id', '=', 'm.id')->on('b.inventory_id', '=', 'i.id')->whereNull('b.deleted_at');
            })
            ->leftJoin('material_units as mu', function ($join): void {
                $join->on('mu.material_id', '=', 'm.id')->where('mu.default_slot', 1)->whereNull('mu.deleted_at');
            })
            ->leftJoin('units as u', 'u.id', '=', 'mu.default_unit_id')
            ->whereNull('m.deleted_at')->whereNull('i.deleted_at')
            ->when($filters['search'] ?? null, fn ($q, $term) => $q->where('m.name', 'like', '%'.$term.'%'))
            ->when($filters['inventory_id'] ?? null, fn ($q, $id) => $q->where('i.id', $id));
        if (($filters['quantity'] ?? 'all') !== 'all') {
            $query->whereRaw('CAST(COALESCE(b.quantity, 0) AS DECIMAL(42, 8)) '.($filters['quantity'] === 'zero' ? '=' : '<>').' 0');
        }

        return ['rows' => $query->select('m.name as material_name', 'i.name as inventory_name', 'u.code as unit_code')
            ->selectRaw('COALESCE(b.quantity, 0) as quantity')->orderBy('m.name')->orderBy('m.id')->orderBy('i.name')->orderBy('i.id')
            ->paginate((int) ($filters['per_page'] ?? 25))->withQueryString(),
            'inventories' => Inventory::query()->orderBy('name')->pluck('name', 'id')];
    }
}
