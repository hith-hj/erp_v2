<?php

declare(strict_types=1);

namespace App\Actions\Materials;

use App\Models\Operational\Material;
use App\Models\Operational\StockBalance;
use App\Models\Operational\StockMovement;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Validation\ValidationException;

final class DeleteMaterial
{
    public function handle(User $actor, string $id, int $version): void
    {
        app(OperationalAccess::class)->authorize($actor, 'materials.delete');
        Material::transactional(function () use ($id, $version): void {
            Material::withTrashed()->orderBy('id')->lockForUpdate()->first();
            $record = Material::query()->lockForUpdate()->findOrFail($id);
            app(\App\Services\Finance\TradeReferenceGuard::class)->archive($record);
            app(\App\Services\Manufacturing\ManufacturingReferenceGuard::class)->archive($record);
            if (\App\Models\Operational\Account::withTrashed()->where('material_id', $id)->exists()
                || Material::withTrashed()->where('parent_id', $id)->exists()
                || StockMovement::query()->where('material_id', $id)->exists()
                || StockBalance::withTrashed()->where('material_id', $id)->where('quantity', '!=', '0')->exists()) {
                throw ValidationException::withMessages(['record' => __('Materials with child records or stock history cannot be archived.')]);
            }
            $record->saveWithVersion($version);
            $record->delete();
        });
    }
}
