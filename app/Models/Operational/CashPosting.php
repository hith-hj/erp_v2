<?php

declare(strict_types=1);

namespace App\Models\Operational;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

final class CashPosting extends OperationalModel
{
    protected $fillable = ['cashier_id', 'destination_id', 'currency_id', 'currency_code', 'kind', 'amount',
        'reason', 'request_key', 'fingerprint', 'reverses_id', 'created_by_user_id'];

    protected static function boot(): void
    {
        parent::boot();
        self::updating(fn () => throw new LogicException('Cash postings are immutable; post a reversal.'));
        self::deleting(fn () => throw new LogicException('Cash postings are immutable; post a reversal.'));
        self::restoring(fn () => throw new LogicException('Cash postings are immutable.'));
    }

    public function cashier(): BelongsTo
    {
        return $this->belongsTo(Cashier::class)->withTrashed();
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Cashier::class, 'destination_id')->withTrashed();
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }

    public function partnerEntry(): HasOne
    {
        return $this->hasOne(PartnerCashEntry::class);
    }
}
