<?php

declare(strict_types=1);

namespace App\Models\Operational;

use LogicException;

final class ManufacturingComponent extends OperationalModel
{
    protected $fillable = ['recipe_id', 'material_id', 'inventory_id', 'unit_id', 'currency_id', 'quantity', 'unit_cost', 'created_by_user_id'];

    protected static function boot(): void
    {
        parent::boot();
        self::updating(fn () => throw new LogicException('Recipe components are immutable.'));
        self::deleting(fn () => throw new LogicException('Archive the recipe instead.'));
        self::restoring(fn () => throw new LogicException('Recipe components are immutable.'));
    }
}
