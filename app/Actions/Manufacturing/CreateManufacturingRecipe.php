<?php

declare(strict_types=1);

namespace App\Actions\Manufacturing;

use App\Models\Operational\Currency;
use App\Models\Operational\Inventory;
use App\Models\Operational\ManufacturingComponent;
use App\Models\Operational\ManufacturingRecipe;
use App\Models\Operational\Material;
use App\Models\Operational\MaterialUnit;
use App\Models\Primary\User;
use App\Services\Manufacturing\ManufacturingRules;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class CreateManufacturingRecipe
{
    public function handle(User $actor, array $input): ManufacturingRecipe
    {
        app(OperationalAccess::class)->authorize($actor, 'manufacturing.create-recipe');
        $data = Validator::make($input, ManufacturingRules::recipe())->validate();
        $data['components'] = array_map(fn ($line) => array_intersect_key($line, array_flip(['material_id', 'inventory_id', 'unit_id', 'currency_id', 'quantity', 'unit_cost'])), $data['components']);
        $fingerprint = hash('sha256', json_encode([$actor->id, $data], JSON_THROW_ON_ERROR));
        try {
            return ManufacturingRecipe::transactional(function () use ($actor, $data, $fingerprint): ManufacturingRecipe {
                if ($existing = ManufacturingRecipe::withTrashed()->where('request_key', $data['request_key'])->first()) {
                    return $this->retry($existing, $fingerprint);
                }
                $ids = array_unique([$data['material_id'], ...array_column($data['components'], 'material_id')]);
                $materials = Material::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
                if ($materials->count() !== count($ids) || $materials->contains(fn ($m) => ! $m->is_active)) {
                    throw ValidationException::withMessages(['material_id' => __('Select active materials in this database.')]);
                }
                MaterialUnit::query()->where('material_id', $data['material_id'])->where('unit_id', $data['unit_id'])->firstOrFail();
                foreach ($data['components'] as $line) {
                    if ($line['material_id'] === $data['material_id']) {
                        throw ValidationException::withMessages(['components' => __('The output material cannot consume itself.')]);
                    }
                    Inventory::query()->where('is_active', true)->findOrFail($line['inventory_id']);
                    MaterialUnit::query()->where('material_id', $line['material_id'])->where('unit_id', $line['unit_id'])->firstOrFail();
                    Currency::query()->findOrFail($line['currency_id']);
                }
                $recipe = ManufacturingRecipe::create([...array_intersect_key($data, array_flip(['name', 'material_id', 'unit_id', 'output_quantity', 'request_key'])), 'fingerprint' => $fingerprint, 'created_by_user_id' => $actor->id]);
                foreach ($data['components'] as $line) {
                    ManufacturingComponent::create([...$line, 'recipe_id' => $recipe->id, 'created_by_user_id' => $actor->id]);
                }

                return $recipe;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $existing = ManufacturingRecipe::withTrashed()->where('request_key', $data['request_key'])->first();
            if ($existing !== null) {
                return $this->retry($existing, $fingerprint);
            }
            throw $exception;
        }
    }

    private function retry(ManufacturingRecipe $recipe, string $fingerprint): ManufacturingRecipe
    {
        if ($recipe->trashed() || ! hash_equals($recipe->fingerprint, $fingerprint)) {
            throw ValidationException::withMessages(['request_key' => __('This request key was already used with different data.')]);
        }

        return $recipe;
    }
}
