<?php

declare(strict_types=1);

namespace App\Services\Partners;

use App\Models\Operational\PartnerCashEntry;
use App\Models\Operational\TradeReturn;
use App\Services\Finance\TradeCreditBalance;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/** Internal calculator; callers must authorize the resolved operational context. */
final class PartnerBalances
{
    public function unallocated(?array $partnerIds = null, ?string $cutoff = null): array
    {
        $totals = [];
        $query = PartnerCashEntry::query()->where('kind', '!=', 'reversal')
            ->when($partnerIds !== null, fn ($q) => $q->whereIn('partner_id', $partnerIds))
            ->when($cutoff, fn ($q) => $q->where('created_at', '<=', $cutoff))
            ->whereDoesntHave('reversal', fn ($q) => $q->when($cutoff, fn ($q) => $q->where('created_at', '<=', $cutoff)));
        foreach ($query->lazyById(500) as $row) {
            $key = $row->partner_id.'|'.$row->role.'|'.$row->currency_id;
            $totals[$key] ??= ['partner_id' => $row->partner_id, 'role' => $row->role, 'currency_id' => $row->currency_id,
                'currency_code' => $row->currency_code, 'received' => '0.00000000', 'paid' => '0.00000000', 'net' => '0.00000000'];
            $field = $row->kind === 'receipt' ? 'received' : 'paid';
            $totals[$key][$field] = (string) BigDecimal::of($totals[$key][$field])->plus($row->amount)->toScale(8);
            $totals[$key]['net'] = (string) BigDecimal::of($totals[$key]['received'])->minus($totals[$key]['paid'])->toScale(8);
        }

        return $totals;
    }

    public function current(array $partnerIds): array
    {
        if ($partnerIds === []) {
            return [];
        }
        $totals = [];
        $ensure = function (string $partner, string $role, string $currency, string $code) use (&$totals): void {
            $totals[$partner][$role][$currency] ??= ['currency' => $code, 'documents' => 0, 'trade_total' => '0.00000000',
                'outstanding' => '0.00000000', 'return_credit' => '0.00000000', 'received' => '0.00000000',
                'paid' => '0.00000000', 'unallocated' => '0.00000000', 'partner_owes' => '0.00000000', 'we_owe' => '0.00000000'];
        };
        $documents = DB::connection('operational')->table('trade_documents as d')->join('trade_bills as b', 'b.trade_document_id', '=', 'd.id')
            ->whereIn('d.partner_id', $partnerIds)->whereNull('d.deleted_at')->whereNull('b.deleted_at')
            ->select('d.id', 'd.partner_id', 'd.kind', 'd.currency_id', 'd.currency_code', 'd.total', 'b.outstanding');
        foreach ($documents->lazyById(500, 'd.id', 'id') as $row) {
            $role = $row->kind === 'sale' ? 'customer' : 'vendor';
            $ensure($row->partner_id, $role, $row->currency_id, $row->currency_code);
            $item = &$totals[$row->partner_id][$role][$row->currency_id];
            $item['documents']++;
            $item['trade_total'] = (string) BigDecimal::of($item['trade_total'])->plus($row->total)->toScale(8);
            $item['outstanding'] = (string) BigDecimal::of($item['outstanding'])->plus($row->outstanding)->toScale(8);
            unset($item);
        }
        TradeReturn::query()->join('trade_documents as d', 'd.id', '=', 'trade_returns.trade_document_id')
            ->whereIn('d.partner_id', $partnerIds)->whereNull('d.deleted_at')
            ->select('trade_returns.*', 'd.partner_id', 'd.kind as document_kind', 'd.currency_id', 'd.currency_code')
            ->chunkById(500, function ($returns) use (&$totals, $ensure): void {
                $credits = app(TradeCreditBalance::class)->forReturns($returns);
                foreach ($returns as $row) {
                    $role = $row->document_kind === 'sale' ? 'customer' : 'vendor';
                    $ensure($row->partner_id, $role, $row->currency_id, $row->currency_code);
                    $item = &$totals[$row->partner_id][$role][$row->currency_id];
                    $item['return_credit'] = (string) BigDecimal::of($item['return_credit'])->plus($credits[$row->id])->toScale(8);
                    unset($item);
                }
            }, 'trade_returns.id', 'id');
        foreach ($this->unallocated($partnerIds) as $row) {
            $ensure($row['partner_id'], $row['role'], $row['currency_id'], $row['currency_code']);
            $item = &$totals[$row['partner_id']][$row['role']][$row['currency_id']];
            $item['received'] = $row['received'];
            $item['paid'] = $row['paid'];
            $item['unallocated'] = $row['net'];
            unset($item);
        }
        foreach ($totals as &$roles) {
            foreach ($roles as $role => &$currencies) {
                foreach ($currencies as &$item) {
                    $net = BigDecimal::of($item['unallocated']);
                    $item['partner_owes'] = (string) BigDecimal::of($role === 'customer' ? $item['outstanding'] : $item['return_credit'])
                        ->plus($net->isNegative() ? $net->negated() : '0')->toScale(8);
                    $item['we_owe'] = (string) BigDecimal::of($role === 'vendor' ? $item['outstanding'] : $item['return_credit'])
                        ->plus($net->isPositive() ? $net : '0')->toScale(8);
                }
            }
        }
        unset($roles, $currencies, $item);

        return $totals;
    }
}
