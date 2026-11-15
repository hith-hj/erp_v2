<?php

declare(strict_types=1);

namespace App\Models\Operational;

use LogicException;

final class TradeCreditApplication extends OperationalModel
{
    protected $fillable = ['trade_return_id', 'trade_bill_id', 'amount', 'reason', 'request_key', 'fingerprint', 'created_by_user_id'];

    protected static function boot(): void
    {
        parent::boot();
        self::updating(fn () => throw new LogicException('Trade history is immutable.'));
        self::deleting(fn () => throw new LogicException('Trade history is immutable.'));
        self::restoring(fn () => throw new LogicException('Trade history is immutable.'));
    }
}
