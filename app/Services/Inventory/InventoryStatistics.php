<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Operational\Currency;
use App\Models\Operational\Inventory;
use App\Models\Operational\StockBalance;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Read-only valuation preview; it never changes stock, prices or accounting. */
final class InventoryStatistics
{
    public static function rules(): array
    {
        return [
            'valuation_currency_id' => ['nullable', 'ulid'],
            'valuation_rate' => ['nullable', 'string', 'regex:/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,8})?$/D', 'not_regex:/^0(?:\.0+)?$/D'],
            'prices' => ['nullable', 'array', 'max:100'],
            'prices.*' => ['nullable', 'string', 'regex:/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,16})?$/D'],
        ];
    }

    public function show(User $actor, string $id, array $filters): array
    {
        app(OperationalAccess::class)->authorize($actor, 'inventories.view');
        app(OperationalAccess::class)->authorize($actor, 'material-reports.view');
        $filters = Validator::make($filters, self::rules() + [
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', 'in:15,25,50,100'],
        ])->validate();
        $inventory = Inventory::query()->findOrFail($id);
        $query = StockBalance::query()->where('inventory_id', $id)
            ->with(['material.defaultUnitMapping.defaultUnit'])
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->whereHas('material', fn ($m) => $m->where('name', 'like', '%'.$search.'%')));
        $balances = (clone $query)->orderBy('material_id')->paginate((int) ($filters['per_page'] ?? 25))->withQueryString();
        $prices = [];
        // A purchase becomes effective when its stock movement is posted, not when drafted.
        $purchases = DB::connection('operational')->table('trade_lines as l')
            ->join('trade_documents as d', 'd.id', '=', 'l.trade_document_id')
            ->join('stock_movements as s', 's.id', '=', 'l.stock_movement_id')
            ->where('d.kind', 'purchase')->whereNull('d.deleted_at')->whereNull('l.deleted_at')->whereNull('s.deleted_at')
            ->whereIn('l.material_id', (clone $query)->select('material_id'))
            ->select('l.id', 'l.material_id', 'l.default_unit_id', 'l.quantity', 'l.normalized_quantity', 'l.unit_price', 'd.currency_rate', 'd.rate_base_id')
            ->orderByDesc('s.created_at')->orderByDesc('s.id')->orderByDesc('l.id');
        foreach ($purchases->lazy(500) as $line) {
            if (isset($prices[$line->material_id])) {
                continue;
            }
            $prices[$line->material_id] = [
                'unit_id' => $line->default_unit_id,
                'currency_id' => $line->rate_base_id,
                'price' => (string) BigDecimal::of($line->quantity)->multipliedBy($line->unit_price)
                    ->multipliedBy($line->currency_rate)->dividedBy($line->normalized_quantity, 16, RoundingMode::HalfUp),
            ];
        }
        $currencies = Currency::withTrashed()->pluck('code', 'id');
        $totals = [];
        $missing = 0;
        foreach ((clone $query)->orderBy('id')->lazyById(500) as $balance) {
            $price = $prices[$balance->material_id] ?? null;
            if ($price === null || $price['unit_id'] !== $balance->material?->defaultUnitMapping?->default_unit_id) {
                if (! BigDecimal::of($balance->quantity)->isZero()) {
                    $missing++;
                }

                continue;
            }
            $key = $price['currency_id'];
            $totals[$key] = (string) BigDecimal::of($totals[$key] ?? '0')
                ->plus(BigDecimal::of($balance->quantity)->multipliedBy($price['price'])->toScale(8, RoundingMode::HalfUp));
        }
        $manualCurrency = empty($filters['valuation_currency_id']) ? Currency::query()->where('default_slot', 1)->first()
            : Currency::query()->findOrFail($filters['valuation_currency_id']);
        $manualTotal = BigDecimal::zero();
        $manualMissing = 0;
        foreach ($balances as $balance) {
            $price = $prices[$balance->material_id] ?? null;
            if ($price !== null && $price['unit_id'] !== $balance->material?->defaultUnitMapping?->default_unit_id) {
                $price = null;
            }
            $balance->setAttribute('valuation_price', $price);
            $manualPrice = $filters['prices'][$balance->material_id] ?? null;
            if ($manualPrice === '') {
                $manualPrice = null;
            }
            // A price in a different rate base is never silently relabelled as the chosen currency.
            if ($manualPrice === null && $price !== null && $price['currency_id'] === $manualCurrency?->id) {
                $manualPrice = $price['price'];
            }
            $value = $manualPrice === null ? null : (string) BigDecimal::of($manualPrice)
                ->multipliedBy($balance->quantity)->multipliedBy(($filters['valuation_rate'] ?? '') === '' ? '1' : $filters['valuation_rate'])->toScale(8, RoundingMode::HalfUp);
            $balance->setAttribute('manual_price', $manualPrice);
            $balance->setAttribute('manual_value', $value);
            if ($value !== null) {
                $manualTotal = $manualTotal->plus($value);
            } elseif (! BigDecimal::of($balance->quantity)->isZero()) {
                $manualMissing++;
            }
        }

        return compact('inventory', 'balances', 'prices', 'currencies', 'totals', 'missing', 'manualCurrency', 'manualTotal', 'manualMissing')
            + ['manualCurrencies' => Currency::query()->orderBy('code')->pluck('code', 'id')]
            + ['tab' => 'statistics', 'materials' => collect()];
    }
}
