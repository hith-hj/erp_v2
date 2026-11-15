<?php

declare(strict_types=1);

namespace App\Models\Operational;

use LogicException;

final class ProductionLine extends OperationalModel
{
    protected $fillable = ['production_run_id', 'kind', 'material_id', 'inventory_id', 'unit_id', 'default_unit_id', 'currency_id', 'quantity', 'conversion_rate', 'normalized_quantity', 'unit_cost', 'currency_rate', 'accepted_rate', 'total_cost', 'stock_movement_id', 'reversal_movement_id', 'created_by_user_id'];

    protected static function boot(): void
    {
        parent::boot();
        self::updating(function (self $line): void {
            if (array_diff(array_keys($line->getDirty()), ['stock_movement_id', 'reversal_movement_id', 'version', 'updated_at']) !== []) {
                throw new LogicException('Production snapshots are immutable.');
            }
        });
        self::deleting(fn () => throw new LogicException('Production snapshots are immutable.'));
        self::restoring(fn () => throw new LogicException('Production snapshots are immutable.'));
    }

    public function material(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Material::class)->withTrashed();
    }

    public function inventory(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Inventory::class)->withTrashed();
    }

    public function unit(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Unit::class)->withTrashed();
    }
}
