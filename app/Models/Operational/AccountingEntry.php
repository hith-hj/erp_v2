<?php

declare(strict_types=1);

namespace App\Models\Operational;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

final class AccountingEntry extends OperationalModel
{
    protected $fillable = ['kind', 'expense_id', 'material_id', 'capital_id', 'contributor_name', 'capital_batch_key', 'capital_batch_fingerprint', 'currency_id', 'currency_code',
        'rate_base_id', 'currency_rate', 'amount', 'cash_posting_id', 'reverses_id', 'reason', 'request_key', 'fingerprint', 'created_by_user_id'];

    protected static function boot(): void
    {
        parent::boot();
        self::updating(fn () => throw new LogicException('Accounting entries are immutable; post a linked reversal.'));
        self::deleting(fn () => throw new LogicException('Accounting entries are immutable; post a linked reversal.'));
        self::restoring(fn () => throw new LogicException('Accounting entries are immutable.'));
    }

    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class)->withTrashed();
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class)->withTrashed();
    }

    public function capital(): BelongsTo
    {
        return $this->belongsTo(Capital::class)->withTrashed();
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
