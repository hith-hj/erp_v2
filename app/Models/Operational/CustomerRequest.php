<?php

declare(strict_types=1);

namespace App\Models\Operational;

final class CustomerRequest extends OperationalModel
{
    protected $fillable = ['status', 'partner_id', 'inventory_id', 'reference', 'note', 'request_key', 'fingerprint',
        'trade_document_id', 'decision_fingerprint', 'reviewed_by_user_id', 'reviewed_at', 'rejection_reason', 'created_by_user_id'];

    public function lines(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CustomerRequestLine::class);
    }
}
