<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Operational\CashPosting;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;

final class CashLedger
{
    public function query(?string $cashierId = null): Builder
    {
        return CashPosting::query()->leftJoin('cash_postings as original', 'original.id', '=', 'cash_postings.reverses_id')
            ->select('cash_postings.*', 'original.kind as original_kind')
            ->when($cashierId, fn ($q) => $q->where(fn ($q) => $q->where('cash_postings.cashier_id', $cashierId)->orWhere('cash_postings.destination_id', $cashierId)));
    }

    public function delta(CashPosting $row, ?string $cashierId = null): BigDecimal
    {
        $kind = $row->kind === 'reversal' ? $row->original_kind : $row->kind;
        $amount = BigDecimal::of($row->amount);
        $delta = $kind === 'deposit' ? $amount : $amount->negated();
        if ($kind === 'transfer') {
            $delta = $cashierId === null ? BigDecimal::zero() : ($row->destination_id === $cashierId ? $amount : $amount->negated());
        }

        return $row->kind === 'reversal' ? $delta->negated() : $delta;
    }

    /** Exact streaming accumulation: SQL SUM on SQLite would convert string money to floating point. */
    public function balances(string $end, ?string $cashierId = null, ?string $before = null): array
    {
        $totals = [];
        foreach ($this->query($cashierId)->where('cash_postings.created_at', '<=', $end)
            ->when($before, fn ($q) => $q->where('cash_postings.created_at', '<', $before))
            ->orderBy('cash_postings.id')->cursor() as $row) {
            $key = $row->currency_id;
            $totals[$key] = (string) BigDecimal::of($totals[$key] ?? '0')->plus($this->delta($row, $cashierId))->toScale(8);
        }

        return $totals;
    }
}
