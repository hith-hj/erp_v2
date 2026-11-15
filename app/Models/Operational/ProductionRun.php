<?php

declare(strict_types=1);

namespace App\Models\Operational;

use LogicException;

final class ProductionRun extends OperationalModel
{
    protected $attributes = ['status' => 'draft'];

    protected $fillable = ['recipe_id', 'inventory_id', 'currency_id', 'base_currency_id', 'currency_code', 'currency_rate', 'quantity', 'total_cost', 'unit_cost', 'status', 'reference', 'note', 'reversal_reason', 'request_key', 'fingerprint', 'created_by_user_id'];

    protected static function boot(): void
    {
        parent::boot();
        self::updating(function (self $run): void {
            if (array_diff(array_keys($run->getDirty()), ['status', 'reversal_reason', 'version', 'updated_at']) !== []) {
                throw new LogicException('Production snapshots are immutable. Create a new draft.');
            }
        });
        self::deleting(function (self $run): void {
            if ($run->status !== 'draft') {
                throw new LogicException('Posted production must be reversed.');
            }
        });
        self::restoring(fn () => throw new LogicException('Create a new production draft.'));
    }

    public function lines(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ProductionLine::class);
    }

    public function recipe(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(ManufacturingRecipe::class)->withTrashed();
    }
}
