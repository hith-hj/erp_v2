<?php

declare(strict_types=1);

namespace App\Models\Operational;

final class MaterialPriceCard extends OperationalModel
{
    protected $fillable = ['material_id', 'name', 'price', 'currency_id', 'unit_id', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function currency(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Currency::class)->withTrashed();
    }

    public function unit(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Unit::class)->withTrashed();
    }
}
