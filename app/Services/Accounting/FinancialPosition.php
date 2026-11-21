<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Operational\AccountingEntry;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

final class FinancialPosition
{
    /** Called inside the report's operational transaction; all events use the same cutoff. */
    public function build(array $data, array $currencyCodes): array
    {
        $end = \App\Support\WorkspaceTime::end($data['cutoff']);
        $totals = [];
        $add = function (string $section, string $currency, string $amount) use (&$totals): void {
            $totals[$section][$currency] = (string) BigDecimal::of($totals[$section][$currency] ?? '0')->plus($amount)->toScale(8);
        };
        foreach (app(CashLedger::class)->balances($end) as $id => $amount) {
            $add('cash', $id, $amount);
        }
        // Never read today's mutable bill.outstanding. Immutable dated origins reconstruct the position.
        $db = DB::connection('operational');
        foreach ($db->table('trade_bills as b')->join('trade_documents as d', 'd.id', '=', 'b.trade_document_id')
            ->where('b.created_at', '<=', $end)->select('d.kind', 'd.currency_id', 'b.amount')->orderBy('b.id')->cursor() as $row) {
            $add($row->kind === 'sale' ? 'receivables' : 'payables', $row->currency_id, $row->amount);
        }
        foreach ($db->table('trade_returns as r')->join('trade_documents as d', 'd.id', '=', 'r.trade_document_id')
            ->where('r.created_at', '<=', $end)->select('d.kind', 'd.currency_id', 'r.amount', 'r.credit_amount')->orderBy('r.id')->cursor() as $row) {
            $add($row->kind === 'sale' ? 'receivables' : 'payables', $row->currency_id, (string) BigDecimal::of($row->amount)->minus($row->credit_amount)->negated());
            $add($row->kind === 'sale' ? 'customer_credits' : 'vendor_credits', $row->currency_id, $row->credit_amount);
        }
        foreach ($db->table('trade_settlements as s')->join('trade_bills as b', 'b.id', '=', 's.trade_bill_id')
            ->join('trade_documents as d', 'd.id', '=', 'b.trade_document_id')
            ->leftJoin('trade_settlement_reversals as r', function ($join) use ($end): void {
                $join->on('r.trade_settlement_id', '=', 's.id')->where('r.created_at', '<=', $end);
            })->where('s.created_at', '<=', $end)->whereNull('r.id')
            ->select('d.kind as document_kind', 'd.currency_id', 's.kind', 's.bill_amount')->orderBy('s.id')->cursor() as $row) {
            $section = $row->kind === 'payment' ? ($row->document_kind === 'sale' ? 'receivables' : 'payables') : ($row->document_kind === 'sale' ? 'customer_credits' : 'vendor_credits');
            $add($section, $row->currency_id, (string) BigDecimal::of($row->bill_amount)->negated());
        }
        foreach ($db->table('trade_credit_applications as a')->join('trade_bills as b', 'b.id', '=', 'a.trade_bill_id')
            ->join('trade_documents as d', 'd.id', '=', 'b.trade_document_id')->where('a.created_at', '<=', $end)
            ->select('d.kind', 'd.currency_id', 'a.amount')->orderBy('a.id')->cursor() as $row) {
            $amount = (string) BigDecimal::of($row->amount)->negated();
            $add($row->kind === 'sale' ? 'receivables' : 'payables', $row->currency_id, $amount);
            $add($row->kind === 'sale' ? 'customer_credits' : 'vendor_credits', $row->currency_id, $amount);
        }
        foreach (AccountingEntry::query()->leftJoin('accounting_entries as original', 'original.id', '=', 'accounting_entries.reverses_id')
            ->where('accounting_entries.created_at', '<=', $end)->whereNotNull('accounting_entries.capital_id')
            ->select('accounting_entries.*', 'original.kind as original_kind')->orderBy('accounting_entries.id')->cursor() as $row) {
            $kind = $row->kind === 'reversal' ? $row->original_kind : $row->kind;
            $amount = BigDecimal::of($row->amount);
            if (($kind === 'capital-withdrawal') !== ($row->kind === 'reversal')) {
                $amount = $amount->negated();
            }
            $add('capital', $row->currency_id, (string) $amount);
        }
        foreach (app(\App\Services\Partners\PartnerBalances::class)->unallocated(null, $end) as $row) {
            $net = BigDecimal::of($row['net']);
            $add($net->isNegative() ? 'partner_advances_paid' : 'partner_advances_received', $row['currency_id'], (string) $net->abs());
        }
        $valuation = app(InventoryValuation::class)->build($data);
        $add('inventory', $data['currency_id'], $valuation['total']);
        $sections = [];
        $breakdown = [];
        foreach (['cash', 'receivables', 'vendor_credits', 'partner_advances_paid', 'inventory', 'payables', 'customer_credits', 'partner_advances_received', 'capital'] as $section) {
            $sum = BigDecimal::zero();
            foreach ($totals[$section] ?? [] as $id => $amount) {
                $converted = BigDecimal::of($amount)->multipliedBy($data['rates'][$id])->toScale(8, RoundingMode::HalfUp);
                $sum = $sum->plus($converted);
                $breakdown[] = ['section' => $section, 'currency_id' => $id, 'currency' => $currencyCodes[$id], 'amount' => $amount,
                    'rate' => $data['rates'][$id], 'converted' => (string) $converted];
            }
            $sections[$section] = (string) $sum->toScale(8);
        }
        $assets = BigDecimal::of($sections['cash'])->plus($sections['receivables'])->plus($sections['vendor_credits'])->plus($sections['inventory'])->plus($sections['partner_advances_paid']);
        $liabilities = BigDecimal::of($sections['payables'])->plus($sections['customer_credits'])->plus($sections['partner_advances_received']);

        return ['cutoff' => $data['cutoff'], 'currency' => $currencyCodes[$data['currency_id']], 'sections' => $sections, 'breakdown' => $breakdown, 'inventory_valuation' => $valuation,
            'profit_loss' => app(ProfitLoss::class)->build($data, $valuation['total'], $currencyCodes),
            'assets' => (string) $assets->toScale(8), 'liabilities' => (string) $liabilities->toScale(8),
            'net_assets' => (string) $assets->minus($liabilities)->toScale(8),
            'residual' => (string) $assets->minus($liabilities)->minus($sections['capital'])->toScale(8), 'generated_at' => now()->toIso8601String()];
    }
}
