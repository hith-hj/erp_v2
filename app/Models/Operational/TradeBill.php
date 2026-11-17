<?php

declare(strict_types=1);

namespace App\Models\Operational;

final class TradeBill extends OperationalModel
{
    protected $fillable = ['trade_document_id', 'amount', 'outstanding', 'created_by_user_id'];

    public function document(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(TradeDocument::class, 'trade_document_id')->withTrashed();
    }
}
