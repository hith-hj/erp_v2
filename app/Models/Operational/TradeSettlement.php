<?php

declare(strict_types=1);

namespace App\Models\Operational;

use LogicException;

final class TradeSettlement extends OperationalModel
{
    protected $fillable = ['trade_bill_id', 'trade_return_id', 'cash_posting_id', 'base_currency_id', 'cashier_currency_id', 'bill_currency_id', 'cashier_rate', 'bill_rate', 'accepted_rate', 'overridden', 'cashier_amount', 'bill_amount', 'kind', 'request_key', 'fingerprint', 'created_by_user_id'];

    protected static function boot(): void
    {
        parent::boot();
        self::updating(fn () => throw new LogicException('Trade history is immutable.'));
        self::deleting(fn () => throw new LogicException('Trade history is immutable.'));
        self::restoring(fn () => throw new LogicException('Trade history is immutable.'));
    }

    public function bill(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(TradeBill::class, 'trade_bill_id');
    }

    public function cashPosting(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(CashPosting::class);
    }

    public function reversal(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(TradeSettlementReversal::class);
    }
}
