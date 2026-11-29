<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Models\Operational\CashPosting;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use stdClass;

final class CashLedger
{
    public function query(?string $cashierId = null): Builder
    {
        return CashPosting::query()->leftJoin('cash_postings as original', 'original.id', '=', 'cash_postings.reverses_id')
            ->select('cash_postings.*', 'original.kind as original_kind')
            ->when($cashierId, fn ($q) => $q->where(fn ($q) => $q->where('cash_postings.cashier_id', $cashierId)->orWhere('cash_postings.destination_id', $cashierId)));
    }

    public function delta(CashPosting|stdClass $row, ?string $cashierId = null): BigDecimal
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
        $query = $this->balanceQuery($end, $cashierId)->when($before, fn ($q) => $q->where('cash_postings.created_at', '<', $before));

        return $this->summarizeBalances($query, $cashierId)['closing'];
    }

    /** @return array{opening: array<string, string>, closing: array<string, string>} */
    public function periodBalances(string $start, string $end, ?string $cashierId = null): array
    {
        $query = $this->balanceQuery($end, $cashierId)
            ->selectRaw('case when cash_postings.created_at < ? then 1 else 0 end as before_opening', [$start]);

        return $this->summarizeBalances($query, $cashierId);
    }

    private function balanceQuery(string $end, ?string $cashierId): Builder
    {
        return $this->query($cashierId)
            ->select('cash_postings.currency_id', 'cash_postings.kind', 'cash_postings.amount', 'cash_postings.destination_id', 'original.kind as original_kind')
            ->where('cash_postings.created_at', '<=', $end)
            ->orderBy('cash_postings.id');
    }

    /** @return array{opening: array<string, string>, closing: array<string, string>} */
    private function summarizeBalances(Builder $query, ?string $cashierId): array
    {
        $opening = [];
        $closing = [];
        $zero = BigDecimal::zero();

        foreach ($query->toBase()->cursor() as $row) {
            $currency = $row->currency_id;
            $delta = $this->delta($row, $cashierId);
            $closing[$currency] ??= $zero;
            if ($row->before_opening ?? false) {
                $opening[$currency] = ($opening[$currency] ?? $zero)->plus($delta);
            } else {
                $closing[$currency] = $closing[$currency]->plus($delta);
            }
        }

        foreach ($opening as $currency => $total) {
            $closing[$currency] = $closing[$currency]->plus($total);
        }

        $format = fn (BigDecimal $total): string => (string) $total->toScale(8);

        return ['opening' => array_map($format, $opening), 'closing' => array_map($format, $closing)];
    }
}
