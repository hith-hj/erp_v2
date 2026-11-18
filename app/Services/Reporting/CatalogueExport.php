<?php

declare(strict_types=1);

namespace App\Services\Reporting;

use App\Enums\ReferenceResource;
use App\Models\Operational\Account;
use App\Models\Operational\Cashier;
use App\Models\Operational\Inventory;
use App\Models\Operational\Material;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use App\Support\CsvDownload;
use Generator;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CatalogueExport
{
    public const RESOURCES = ['materials', 'inventories', 'cashiers', 'accounts', 'currencies', 'units', 'partners', 'partner-types', 'account-types', 'expenses'];

    public static function rules(): array
    {
        return ['search' => ['nullable', 'string', 'max:255'], 'type' => ['nullable', 'ulid']];
    }

    public function balances(User $actor, string $inventoryId, array $input): StreamedResponse
    {
        app(OperationalAccess::class)->authorize($actor, 'inventories.export');
        app(OperationalAccess::class)->authorize($actor, 'inventories.view');
        $filters = Validator::make($input, self::rules())->validate();
        $inventory = app(\App\Services\Tenancy\ArchivedDataAccess::class)->query($actor, Inventory::class)->findOrFail($inventoryId);
        $query = \App\Models\Operational\StockBalance::query()->where('inventory_id', $inventoryId)->with('material.defaultUnitMapping.defaultUnit')
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->whereHas('material', fn ($m) => $m->where('name', 'like', '%'.$search.'%')));
        $rows = (function () use ($query, $inventory): Generator {
            foreach ($query->orderBy('id')->lazy(250) as $row) {
                yield [$inventory->id, $inventory->name, $row->material_id, $row->material?->name, $row->quantity, $row->material?->defaultUnitMapping?->defaultUnit?->code];
            }
        })();

        return CsvDownload::make('inventory-balances.csv', ['Inventory ID', 'Inventory', 'Material ID', 'Material', 'Quantity', 'Base unit'], $rows);
    }

    public function download(User $actor, string $resource, array $input): StreamedResponse
    {
        abort_unless(in_array($resource, self::RESOURCES, true), 404);
        app(OperationalAccess::class)->authorize($actor, $resource.'.export');
        $filters = Validator::make($input, self::rules())->validate();
        $reference = ReferenceResource::tryFrom($resource);
        $model = $reference?->model() ?? match ($resource) {
            'materials' => Material::class, 'inventories' => Inventory::class,
            'cashiers' => Cashier::class, 'accounts' => Account::class,
        };
        $query = $model::query();
        if ($resource === 'accounts') {
            $query->with(['material', 'accountType'])->when($filters['search'] ?? null,
                fn ($q, $search) => $q->where(fn ($q) => $q->whereHas('material', fn ($m) => $m->where('name', 'like', '%'.$search.'%'))
                    ->orWhereHas('accountType', fn ($t) => $t->where('name', 'like', '%'.$search.'%'))));
        } else {
            $query->when($filters['search'] ?? null, fn ($q, $search) => $q->where(function ($q) use ($search, $reference): void {
                $q->where('name', 'like', '%'.$search.'%');
                if ($q->getModel() instanceof Material) {
                    $q->orWhere('description', 'like', '%'.$search.'%');
                }
                if ($reference?->hasCode()) {
                    $q->orWhere('code', 'like', '%'.$search.'%');
                }
            }));
        }
        if ($resource === 'materials') {
            $query->with(['parent', 'defaultUnitMapping.defaultUnit']);
        } elseif ($resource === 'cashiers') {
            $query->with('currency');
        } elseif ($resource === 'partners') {
            $query->with(['types', 'details'])->when($filters['type'] ?? null,
                fn ($q, $type) => $q->whereHas('types', fn ($types) => $types->whereKey($type)));
        }
        $headers = ['ID', 'Name'];
        $columns = match ($resource) {
            'materials' => ['Description', 'Type', 'Parent', 'Default unit', 'Active'],
            'inventories' => ['Active', 'Default'],
            'cashiers' => ['Currency', 'Active', 'Default'],
            'accounts' => ['Account type', 'Active'],
            'currencies' => ['Code', 'Rate', 'Default'],
            'partners' => ['Code', 'Active', 'Types', 'First name', 'Last name', 'Email', 'Phone', 'Address', 'Tax number', 'Notes'],
            default => $reference?->hasCode() ? ['Code'] : [],
        };
        $rows = (function () use ($query, $resource): Generator {
            foreach ($query->orderBy('id')->lazy(250) as $row) {
                $values = match ($resource) {
                    'materials' => [$row->description, $row->type, $row->parent?->name, $row->defaultUnitMapping?->defaultUnit?->code, (int) $row->is_active],
                    'inventories' => [(int) $row->is_active, (int) $row->is_default],
                    'cashiers' => [$row->currency?->code, (int) $row->is_active, (int) $row->is_default],
                    'accounts' => [$row->accountType?->name, (int) $row->is_active],
                    'currencies' => [$row->code, $row->rate_to_default, (int) $row->is_default],
                    'partners' => [$row->code, (int) $row->is_active, $row->types->pluck('code')->sort()->join('|'),
                        $row->details?->first_name, $row->details?->last_name, $row->details?->email, $row->details?->phone,
                        $row->details?->address, $row->details?->tax_number, $row->details?->notes],
                    'units', 'partner-types' => [$row->code],
                    default => [],
                };
                yield [$row->id, $resource === 'accounts' ? $row->material?->name : $row->name, ...$values, $row->created_at?->toDateTimeString()];
            }
        })();

        return CsvDownload::make($resource.'.csv', [...$headers, ...$columns, 'Created at'], $rows);
    }
}
