<?php

declare(strict_types=1);

namespace App\Models\Operational;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

final class PartnerCashEntry extends OperationalModel
{
    protected $fillable = ['partner_id', 'role', 'kind', 'currency_id', 'currency_code', 'amount',
        'base_currency_id', 'currency_rate', 'cashier_rate', 'accepted_rate', 'overridden', 'cash_posting_id',
        'reverses_id', 'reason', 'request_key', 'fingerprint', 'created_by_user_id'];

    protected static function boot(): void
    {
        parent::boot();
        self::updating(fn () => throw new LogicException('Partner cash entries are immutable; post a linked reversal.'));
        self::deleting(fn () => throw new LogicException('Partner cash entries are immutable; post a linked reversal.'));
        self::restoring(fn () => throw new LogicException('Partner cash entries are immutable.'));
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class)->withTrashed();
    }

    public function cashPosting(): BelongsTo
    {
        return $this->belongsTo(CashPosting::class);
    }

    public function original(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_id');
    }

    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }
}
