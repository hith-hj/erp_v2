<?php

declare(strict_types=1);

namespace App\Models\Operational;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

final class StockMovement extends OperationalModel
{
    protected $fillable = [
        'inventory_id', 'destination_id', 'material_id', 'unit_id', 'default_unit_id', 'kind',
        'entered_quantity', 'conversion_rate', 'quantity', 'reason', 'request_key', 'fingerprint',
        'reverses_id', 'created_by_user_id',
    ];

    protected static function boot(): void
    {
        parent::boot();
        self::updating(fn () => throw new LogicException('Stock movements are immutable; post a reversal.'));
        self::deleting(fn () => throw new LogicException('Stock movements are immutable; post a reversal.'));
        self::restoring(fn () => throw new LogicException('Stock movements are immutable.'));
    }

    public function reversal(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(self::class, 'reverses_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class)->withTrashed();
    }

    public function inventory(): BelongsTo
    {
        return $this->belongsTo(Inventory::class)->withTrashed();
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Inventory::class, 'destination_id')->withTrashed();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class)->withTrashed();
    }

    public function defaultUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'default_unit_id')->withTrashed();
    }
}
