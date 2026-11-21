<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

final class ProfitLoss
{
    /** Periodic inventory method; expenses are recorded payments less recoveries. */
    public function build(array $data, string $closingInventory, array $currencyCodes): array
    {
        $start = \App\Support\WorkspaceTime::start($data['period_start']);
        $end = \App\Support\WorkspaceTime::end($data['cutoff']);
        $totals = [];
        $add = function (string $section, string $currency, string $amount) use (&$totals): void {
            $totals[$section][$currency] = BigDecimal::of($totals[$section][$currency] ?? '0')->plus($amount);
        };
        $db = DB::connection('operational');
        // Bill creation is the posting event; drafts and settlement dates do not recognize sales/purchases.
        foreach ($db->table('trade_bills as b')->join('trade_documents as d', 'd.id', '=', 'b.trade_document_id')
            ->whereBetween('b.created_at', [$start, $end])->select('d.kind', 'd.currency_id', 'b.amount')->orderBy('b.id')->cursor() as $row) {
            $add($row->kind === 'sale' ? 'sales' : 'purchases', $row->currency_id, $row->amount);
        }
        foreach ($db->table('trade_returns as r')->join('trade_documents as d', 'd.id', '=', 'r.trade_document_id')
            ->whereBetween('r.created_at', [$start, $end])->select('d.kind', 'd.currency_id', 'r.amount')->orderBy('r.id')->cursor() as $row) {
            $add($row->kind === 'sale' ? 'sales_returns' : 'purchase_returns', $row->currency_id, $row->amount);
        }
        foreach ($db->table('accounting_entries as e')->leftJoin('accounting_entries as original', 'original.id', '=', 'e.reverses_id')
            ->whereBetween('e.created_at', [$start, $end])->select('e.kind', 'e.currency_id', 'e.amount', 'original.kind as original_kind')
            ->orderBy('e.id')->cursor() as $row) {
            $kind = $row->kind === 'reversal' ? $row->original_kind : $row->kind;
            if (! in_array($kind, ['expense-payment', 'expense-receipt'], true)) {
                continue;
            }
            $amount = BigDecimal::of($row->amount);
            $add($kind === 'expense-payment' ? 'expense_payments' : 'expense_recoveries', $row->currency_id,
                (string) ($row->kind === 'reversal' ? $amount->negated() : $amount));
        }
        $sections = [];
        $breakdown = [];
        foreach (['sales', 'sales_returns', 'purchases', 'purchase_returns', 'expense_payments', 'expense_recoveries'] as $section) {
            $sum = BigDecimal::zero();
            foreach ($totals[$section] ?? [] as $currency => $amount) {
                $converted = $amount->multipliedBy($data['rates'][$currency])->toScale(8, RoundingMode::HalfUp);
                $sum = $sum->plus($converted);
                $breakdown[] = ['section' => $section, 'currency' => $currencyCodes[$currency], 'amount' => (string) $amount->toScale(8),
                    'rate' => $data['rates'][$currency], 'converted' => (string) $converted];
            }
            $sections[$section] = $sum;
        }
        $opening = app(InventoryValuation::class)->opening($data);
        $sections['opening_inventory'] = BigDecimal::of($opening['total']);
        $sections['closing_inventory'] = BigDecimal::of($closingInventory);
        $sections['net_sales'] = $sections['sales']->minus($sections['sales_returns']);
        $sections['net_purchases'] = $sections['purchases']->minus($sections['purchase_returns']);
        $sections['cost_of_goods_sold'] = $sections['opening_inventory']->plus($sections['net_purchases'])->minus($sections['closing_inventory']);
        $sections['gross_profit'] = $sections['net_sales']->minus($sections['cost_of_goods_sold']);
        $sections['net_expenses'] = $sections['expense_payments']->minus($sections['expense_recoveries']);
        $sections['net_profit'] = $sections['gross_profit']->minus($sections['net_expenses']);

        return ['start' => $data['period_start'], 'end' => $data['cutoff'], 'basis' => 'periodic-inventory-paid-expenses-v1',
            'opening_inventory_valuation' => $opening,
            'sections' => array_map(fn (BigDecimal $amount) => (string) $amount->toScale(8), $sections), 'breakdown' => $breakdown];
    }
}
