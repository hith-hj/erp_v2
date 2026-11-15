<?php

declare(strict_types=1);

namespace App\Actions\Manufacturing;

use App\Exceptions\StaleRecordException;
use App\Models\Operational\ManufacturingRecipe;
use App\Models\Operational\ProductionRun;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Validation\ValidationException;

final class ArchiveManufacturingRecipe
{
    public function handle(User $actor, string $id, int $version): void
    {
        app(OperationalAccess::class)->authorize($actor, 'manufacturing.delete-recipe');
        ManufacturingRecipe::transactional(function () use ($id, $version): void {
            $recipe = ManufacturingRecipe::query()->lockForUpdate()->findOrFail($id);
            if (ProductionRun::query()->where('recipe_id', $id)->where('status', 'draft')->exists()) {
                throw ValidationException::withMessages(['record' => __('Finish or delete draft production before archiving its recipe.')]);
            }
            if ($recipe->version !== $version) {
                throw StaleRecordException::for(ManufacturingRecipe::class, $id, $version, $recipe->version);
            }
            $recipe->delete();
        });
    }
}
