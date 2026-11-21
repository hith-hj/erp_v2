<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InventoryValuation
{
    public function opening(array $data): array
    {
        $cutoff = \Carbon\CarbonImmutable::parse($data['period_start'])->subDay()->toDateString();
        try {
            return $this->build(array_replace($data, ['cutoff' => $cutoff,
                'valuation_method' => $data['opening_valuation_method'] === 'manual' ? 'manual' : $data['valuation_method'],
                'inventory_value' => $data['opening_inventory_value'] ?? '0']));
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(['opening_valuation_method' => $exception->validator->errors()->all()]);
        }
    }

    /** Report-only purchase-price valuation; never changes stock or production costing. */
    public function build(array $data): array
    {
        $method = $data['valuation_method'];
        if ($method === 'manual') {
            return ['method' => $method, 'cutoff' => $data['cutoff'], 'total' => (string) BigDecimal::of($data['inventory_value'])->toScale(8), 'materials' => []];
        }
        $end = \App\Support\WorkspaceTime::end($data['cutoff']);
        $db = DB::connection('operational');
        $quantities = [];
        $units = [];
        foreach ($db->table('stock_movements as s')->leftJoin('stock_movements as original', 'original.id', '=', 's.reverses_id')
            ->where('s.created_at', '<=', $end)->select('s.material_id', 's.default_unit_id', 's.kind', 's.quantity', 'original.kind as original_kind')
            ->orderBy('s.id')->cursor() as $row) {
            $kind = $row->kind === 'reversal' ? $row->original_kind : $row->kind;
            if ($kind === 'transfer') {
                continue;
            }
            if (isset($units[$row->material_id]) && $units[$row->material_id] !== $row->default_unit_id) {
                throw ValidationException::withMessages(['valuation_method' => __('Stock base units must agree for automatic inventory valuation.')]);
            }
            $units[$row->material_id] = $row->default_unit_id;
            $delta = BigDecimal::of($row->quantity);
            if (($kind === 'withdrawal') !== ($row->kind === 'reversal')) {
                $delta = $delta->negated();
            }
            $quantities[$row->material_id] = ($quantities[$row->material_id] ?? BigDecimal::zero())->plus($delta);
        }
        $quantities = array_filter($quantities, fn (BigDecimal $quantity) => $quantity->isGreaterThan(0));
        $prices = [];
        // Linked movement time is the purchase posting time, not the earlier draft timestamp.
        foreach ($db->table('trade_lines as l')->join('trade_documents as d', 'd.id', '=', 'l.trade_document_id')
            ->join('stock_movements as s', 's.id', '=', 'l.stock_movement_id')->join('materials as m', 'm.id', '=', 'l.material_id')
            ->join('units as u', 'u.id', '=', 'l.default_unit_id')
            ->where('d.kind', 'purchase')->where('s.created_at', '<=', $end)
            ->select('l.id', 'l.material_id', 'l.quantity', 'l.normalized_quantity', 'l.unit_price', 'l.default_unit_id',
                'd.id as document_id', 'd.currency_id', 'm.name', 'u.code as unit_code')
            ->orderByDesc('s.created_at')->orderByDesc('s.id')->orderByDesc('l.id')->cursor() as $row) {
            if (! isset($quantities[$row->material_id]) || ($method === 'last' && isset($prices[$row->material_id]))) {
                continue;
            }
            $cost = BigDecimal::of($row->quantity)->multipliedBy($row->unit_price)->multipliedBy($data['rates'][$row->currency_id]);
            $normalized = BigDecimal::of($row->normalized_quantity);
            if ($normalized->isLessThanOrEqualTo(0)) {
                throw ValidationException::withMessages(['valuation_method' => __('Purchase quantities must be positive for automatic inventory valuation.')]);
            }
            $prior = $prices[$row->material_id] ?? null;
            if ($units[$row->material_id] !== $row->default_unit_id) {
                throw ValidationException::withMessages(['valuation_method' => __('Purchase base units must agree for automatic inventory valuation.')]);
            }
            $prices[$row->material_id] = [
                'name' => $row->name, 'default_unit_id' => $row->default_unit_id, 'unit_code' => $row->unit_code,
                'cost' => ($prior['cost'] ?? BigDecimal::zero())->plus($cost),
                'quantity' => ($prior['quantity'] ?? BigDecimal::zero())->plus($normalized),
                'purchase_count' => ($prior['purchase_count'] ?? 0) + 1,
                'latest_line_id' => $prior['latest_line_id'] ?? $row->id,
                'latest_document_id' => $prior['latest_document_id'] ?? $row->document_id,
            ];
        }
        if (array_diff_key($quantities, $prices) !== []) {
            throw ValidationException::withMessages(['valuation_method' => __('Some stocked materials have no posted purchase price at the cutoff. Use manual valuation or record their purchase history.')]);
        }
        $total = BigDecimal::zero();
        $materials = [];
        ksort($quantities);
        foreach ($quantities as $id => $quantity) {
            $price = $prices[$id];
            // Divide only at the end, preserving exact unit conversion and weighted averages.
            $value = $quantity->multipliedBy($price['cost'])->dividedBy($price['quantity'], 8, RoundingMode::HalfUp);
            $total = $total->plus($value);
            $materials[] = ['material_id' => $id, 'name' => $price['name'], 'default_unit_id' => $price['default_unit_id'], 'unit_code' => $price['unit_code'],
                'quantity' => (string) $quantity, 'unit_price' => (string) $price['cost']->dividedBy($price['quantity'], 16, RoundingMode::HalfUp),
                'value' => (string) $value, 'purchase_count' => $price['purchase_count'],
                'purchase_quantity' => (string) $price['quantity'], 'purchase_cost' => (string) $price['cost'],
                'latest_line_id' => $price['latest_line_id'], 'latest_document_id' => $price['latest_document_id']];
        }

        return ['method' => $method, 'cutoff' => $data['cutoff'], 'total' => (string) $total->toScale(8), 'materials' => $materials];
    }
}
