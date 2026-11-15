<?php

declare(strict_types=1);

namespace App\Services\Manufacturing;

use App\Models\Operational\Currency;
use App\Models\Operational\Inventory;
use App\Models\Operational\ManufacturingComponent;
use App\Models\Operational\ManufacturingRecipe;
use App\Models\Operational\Material;
use App\Models\Operational\OperationalModel;
use App\Models\Operational\ProductionLine;
use App\Models\Operational\ProductionRun;
use App\Models\Operational\Unit;
use Illuminate\Validation\ValidationException;

final class ManufacturingReferenceGuard
{
    public function archive(OperationalModel $record): void
    {
        $column = match (true) {
            $record instanceof Material => 'material_id', $record instanceof Inventory => 'inventory_id',
            $record instanceof Currency => 'currency_id', $record instanceof Unit => 'unit_id', default => null,
        };
        if ($column === null) {
            return;
        }
        $used = ManufacturingComponent::withTrashed()->where($column, $record->id)->exists()
            || ProductionLine::withTrashed()->where($column, $record->id)->exists();
        if ($record instanceof Material || $record instanceof Unit) {
            $used = $used || ManufacturingRecipe::withTrashed()->where($column, $record->id)->exists();
        }
        if ($record instanceof Currency) {
            $used = $used || ProductionRun::withTrashed()->where('base_currency_id', $record->id)->exists();
        }
        if ($used) {
            throw ValidationException::withMessages(['record' => __('Records used by manufacturing cannot be archived.')]);
        }
    }
}
