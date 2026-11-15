<?php

declare(strict_types=1);

namespace App\Models\Operational;

use LogicException;

final class TradeSettlementReversal extends OperationalModel
{
    protected $fillable = ['trade_settlement_id', 'cash_posting_id', 'reason', 'request_key', 'fingerprint', 'created_by_user_id'];

    protected static function boot(): void
    {
        parent::boot();
        self::updating(fn () => throw new LogicException('Trade history is immutable.'));
        self::deleting(fn () => throw new LogicException('Trade history is immutable.'));
        self::restoring(fn () => throw new LogicException('Trade history is immutable.'));
    }
}
