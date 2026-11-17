<?php

declare(strict_types=1);

namespace App\Models\Operational;

use LogicException;

final class TradeReturn extends OperationalModel
{
    protected $fillable = ['trade_document_id', 'mode', 'amount', 'credit_amount', 'reason', 'request_key', 'fingerprint', 'created_by_user_id'];

    protected static function boot(): void
    {
        parent::boot();
        self::updating(fn () => throw new LogicException('Trade history is immutable.'));
        self::deleting(fn () => throw new LogicException('Trade history is immutable.'));
        self::restoring(fn () => throw new LogicException('Trade history is immutable.'));
    }

    public function document(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(TradeDocument::class, 'trade_document_id')->withTrashed();
    }
}
