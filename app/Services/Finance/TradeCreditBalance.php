<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Models\Operational\TradeCreditApplication;
use App\Models\Operational\TradeReturn;
use App\Models\Operational\TradeSettlement;
use App\Models\Operational\TradeSettlementReversal;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

final class TradeCreditBalance
{
    /** Caller must hold the source document lock before consuming this balance. */
    public function remaining(TradeReturn $return): BigDecimal
    {
        return $this->forReturns(collect([$return]))[$return->id];
    }

    /** @param Collection<int, TradeReturn> $returns
     * @return array<string, BigDecimal>
     */
    public function forReturns(Collection $returns): array
    {
        $balances = [];
        foreach ($returns as $return) {
            $balances[$return->id] = BigDecimal::of($return->credit_amount)->toScale(8);
        }
        if ($balances === []) {
            return [];
        }
        $refunds = TradeSettlement::query()->whereIn('trade_return_id', array_keys($balances))
            ->whereNotIn('id', TradeSettlementReversal::query()->select('trade_settlement_id'))->get(['trade_return_id', 'bill_amount']);
        foreach ($refunds as $refund) {
            $balances[$refund->trade_return_id] = $balances[$refund->trade_return_id]->minus($refund->bill_amount);
        }
        foreach (TradeCreditApplication::query()->whereIn('trade_return_id', array_keys($balances))->get(['trade_return_id', 'amount']) as $application) {
            $balances[$application->trade_return_id] = $balances[$application->trade_return_id]->minus($application->amount);
        }

        return $balances;
    }
}
