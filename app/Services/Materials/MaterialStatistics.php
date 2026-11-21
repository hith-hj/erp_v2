<?php

declare(strict_types=1);

namespace App\Services\Materials;

use App\Models\Operational\Inventory;
use App\Models\Operational\Material;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use App\Support\CsvDownload;
use Brick\Math\BigDecimal;
use Generator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class MaterialStatistics
{
    public static function rules(): array
    {
        return [
            'material_id' => ['nullable', 'ulid'],
            'inventory_id' => ['nullable', 'ulid'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'kind' => ['nullable', Rule::in(['purchase', 'sale'])],
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ];
    }

    public function export(User $actor, array $input): StreamedResponse
    {
        app(OperationalAccess::class)->authorize($actor, 'material-reports.export');
        $filters = Validator::make($input, array_replace(self::rules(), ['material_id' => ['required', 'ulid']]))->validate();
        $material = app(\App\Services\Tenancy\ArchivedDataAccess::class)->query($actor, Material::class)->findOrFail($filters['material_id']);
        if (! empty($filters['inventory_id'])) {
            app(\App\Services\Tenancy\ArchivedDataAccess::class)->query($actor, Inventory::class)->findOrFail($filters['inventory_id']);
        }
        $query = $this->events($filters, $actor)->orderBy('occurred_at')->orderBy('event_id');
        $rows = (function () use ($query, $material): Generator {
            foreach ($query->lazy(500) as $row) {
                yield [$row->event_id, $material->name, $row->occurred_at, $row->kind, $row->is_return,
                    $row->document_id, $row->inventory_name, $row->quantity, $row->unit_code,
                    $row->normalized_quantity, $row->base_unit_code, $row->unit_price, $row->amount, $row->currency_code, $row->currency_rate];
            }
        })();

        return CsvDownload::make('material-statistics.csv', ['Event', 'Material', 'Date', 'Kind', 'Return', 'Document', 'Inventory',
            'Quantity', 'Unit', 'Normalized quantity', 'Base unit', 'Unit price', 'Amount', 'Currency', 'Recorded rate'], $rows);
    }

    public function index(User $actor, array $input): array
    {
        app(OperationalAccess::class)->authorize($actor, 'material-reports.view');
        $filters = Validator::make($input, self::rules())->validate();
        $material = empty($filters['material_id']) ? null : app(\App\Services\Tenancy\ArchivedDataAccess::class)->query($actor, Material::class)->findOrFail($filters['material_id']);
        $inventory = empty($filters['inventory_id']) ? null : app(\App\Services\Tenancy\ArchivedDataAccess::class)->query($actor, Inventory::class)->findOrFail($filters['inventory_id']);
        $summary = [];
        $entries = null;
        if ($material !== null) {
            $query = $this->events($filters, $actor);
            $entries = (clone $query)->orderByDesc('occurred_at')->orderByDesc('event_id')
                ->paginate(25, ['*'], 'page', (int) ($filters['page'] ?? 1))->withQueryString();
            // Amounts are stored as decimal strings. SQL SUM on SQLite would lose precision.
            // MySQL PDO buffers cursor results; keyset batches bound driver memory as well as PHP objects.
            foreach ((clone $query)->lazyById(500, 'events.event_id', 'event_id') as $event) {
                $key = $event->currency_code;
                $kind = $event->kind.($event->is_return ? '-return' : '');
                $summary[$key][$kind] = (string) BigDecimal::of($summary[$key][$kind] ?? '0')->plus($event->amount)->toScale(8);
            }
        }
        $materials = app(\App\Services\Tenancy\ArchivedDataAccess::class)->query($actor, Material::class)->when($filters['search'] ?? null, fn ($q, $search) => $q->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')->limit(100)->pluck('name', 'id');
        if ($material !== null) {
            $materials->put($material->id, $material->name);
        }
        $inventories = app(\App\Services\Tenancy\ArchivedDataAccess::class)->query($actor, Inventory::class)->orderBy('name')->limit(100)->pluck('name', 'id');
        if ($inventory !== null) {
            $inventories->put($inventory->id, $inventory->name);
        }

        return compact('material', 'materials', 'inventories', 'entries', 'summary');
    }

    private function events(array $filters, User $actor): Builder
    {
        $originals = DB::connection('operational')->table('trade_lines as l')
            ->join('trade_documents as d', 'd.id', '=', 'l.trade_document_id')
            ->join('stock_movements as m', 'm.id', '=', 'l.stock_movement_id')
            ->whereNull('l.deleted_at')->whereNull('d.deleted_at')->whereNull('m.deleted_at')
            ->selectRaw('l.id as event_id, d.id as document_id, d.kind, d.inventory_id, d.currency_code, d.currency_rate, l.material_id, m.created_at as occurred_at, l.quantity, m.quantity as normalized_quantity, l.unit_price, l.total as amount, 0 as is_return, l.unit_id, l.default_unit_id');
        $returns = DB::connection('operational')->table('trade_return_lines as r')
            ->join('trade_returns as h', 'h.id', '=', 'r.trade_return_id')
            ->join('trade_lines as l', 'l.id', '=', 'r.trade_line_id')
            ->join('trade_documents as d', 'd.id', '=', 'l.trade_document_id')
            ->join('stock_movements as m', 'm.id', '=', 'r.stock_movement_id')
            ->whereNull('r.deleted_at')->whereNull('h.deleted_at')->whereNull('l.deleted_at')->whereNull('d.deleted_at')->whereNull('m.deleted_at')
            ->selectRaw('r.id as event_id, d.id as document_id, d.kind, d.inventory_id, d.currency_code, d.currency_rate, l.material_id, h.created_at as occurred_at, r.quantity, m.quantity as normalized_quantity, l.unit_price, r.amount, 1 as is_return, l.unit_id, l.default_unit_id');

        return DB::connection('operational')->query()->fromSub($originals->unionAll($returns), 'events')
            ->join('inventories as i', 'i.id', '=', 'events.inventory_id')
            ->join('units as u', 'u.id', '=', 'events.unit_id')
            ->join('units as b', 'b.id', '=', 'events.default_unit_id')
            ->when(! \Illuminate\Support\Facades\Gate::forUser($actor->fresh())->allows('access-archived-data'),
                fn ($query) => $query->whereNull('i.deleted_at')->whereNull('u.deleted_at')->whereNull('b.deleted_at'))
            ->select('events.*', 'i.name as inventory_name', 'u.code as unit_code', 'b.code as base_unit_code')
            ->where('events.material_id', $filters['material_id'])
            ->when($filters['inventory_id'] ?? null, fn ($q, $id) => $q->where('events.inventory_id', $id))
            ->when($filters['kind'] ?? null, fn ($q, $kind) => $q->where('events.kind', $kind))
            ->when($filters['from'] ?? null, fn ($q, $date) => $q->where('occurred_at', '>=', \App\Support\WorkspaceTime::start($date)))
            ->when($filters['to'] ?? null, fn ($q, $date) => $q->where('occurred_at', '<=', \App\Support\WorkspaceTime::end($date)));
    }
}
