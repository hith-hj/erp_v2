<?php

declare(strict_types=1);

namespace App\Models\Operational;

final class TradeDocument extends OperationalModel
{
    protected $fillable = ['source', 'kind', 'requires_pricing', 'status', 'partner_id', 'inventory_id', 'currency_id', 'currency_code', 'rate_base_id', 'currency_rate', 'reference', 'note', 'mark', 'level', 'recorded_discount', 'total', 'request_key', 'fingerprint', 'created_by_user_id'];

    public function partner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Partner::class)->withTrashed();
    }

    public function bill(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(TradeBill::class);
    }
}
