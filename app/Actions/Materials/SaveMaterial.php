<?php

declare(strict_types=1);

namespace App\Actions\Materials;

use App\Models\Operational\Material;
use App\Models\Operational\StockMovement;
use App\Models\Primary\User;
use App\Services\Materials\MaterialRules;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class SaveMaterial
{
    public function handle(User $actor, array $input, ?string $id = null): Material
    {
        app(OperationalAccess::class)->authorize($actor, 'materials.'.($id === null ? 'create' : 'update'));
        $data = Validator::make($input, MaterialRules::record($id !== null))->validate();

        return Material::transactional(function () use ($actor, $data, $id): Material {
            // One stable catalogue lock serializes parent edits, including cycle checks.
            Material::withTrashed()->orderBy('id')->lockForUpdate()->first();
            $record = $id === null ? new Material(['type' => 'base', 'is_active' => true]) : Material::query()->lockForUpdate()->findOrFail($id);
            if (array_key_exists('parent_id', $data)) {
                $parentId = $data['parent_id'];
                $visited = [];
                while ($parentId !== null) {
                    if ($parentId === $id || isset($visited[$parentId]) || count($visited) >= 100) {
                        throw ValidationException::withMessages(['parent_id' => __('Material parents must not form a cycle or exceed 100 levels.')]);
                    }
                    $visited[$parentId] = true;
                    $parentId = Material::query()->findOrFail($parentId)->parent_id;
                }
            }
            if ($id !== null && isset($data['type']) && $data['type'] !== $record->type && StockMovement::query()->where('material_id', $id)->exists()) {
                throw ValidationException::withMessages(['type' => __('The type of a material with stock history cannot be changed.')]);
            }
            $record->fill(Arr::except($data, ['version']));
            if ($id === null) {
                $record->created_by_user_id = $actor->id;
                $record->save();
            } else {
                $record->saveWithVersion((int) $data['version']);
            }

            return $record->refresh();
        });
    }
}
