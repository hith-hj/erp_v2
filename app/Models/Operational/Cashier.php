<?php

declare(strict_types=1);

namespace App\Models\Operational;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Cashier extends OperationalModel
{
    protected $fillable = ['name', 'currency_id', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'default_slot' => 'integer'];
    }

    public function getIsDefaultAttribute(): bool
    {
        return $this->default_slot === 1;
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class)->withTrashed();
    }
}
