<?php

declare(strict_types=1);

namespace App\Models\Operational;

use LogicException;

final class TradeLine extends OperationalModel
{
    protected $fillable = ['trade_document_id', 'material_id', 'unit_id', 'default_unit_id', 'quantity', 'conversion_rate', 'normalized_quantity', 'unit_price', 'total', 'stock_movement_id', 'created_by_user_id'];

    protected static function boot(): void
    {
        parent::boot();
        $guard = function (self $line): void {
            if (TradeDocument::withTrashed()->findOrFail($line->trade_document_id)->status !== 'draft') {
                throw new LogicException('Saved document lines are immutable; use a linked return.');
            }
        };
        self::updating($guard);
        self::deleting($guard);
        self::restoring($guard);
    }
}
