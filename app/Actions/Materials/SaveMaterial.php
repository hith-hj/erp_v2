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
    private const MAX_PARENT_DEPTH = 100;

    public function handle(User $actor, array $input, ?string $id = null): Material
    {
        app(OperationalAccess::class)->authorize($actor, 'materials.'.($id === null ? 'create' : 'update'));
        $data = Validator::make($input, MaterialRules::record($id !== null))->validate();

        return $this->persist($actor, $data, $id);
    }

    public function move(User $actor, string $id, array $input): Material
    {
        app(OperationalAccess::class)->authorize($actor, 'materials.update');
        $data = Validator::make($input, MaterialRules::move())->validate();

        return $this->persist($actor, $data, $id);
    }

    private function persist(User $actor, array $data, ?string $id): Material
    {
        return Material::transactional(function () use ($actor, $data, $id): Material {
            // One stable catalogue lock serializes parent edits, including cycle checks.
            Material::withTrashed()->orderBy('id')->lockForUpdate()->first();
            $record = $id === null ? new Material(['type' => 'base', 'is_active' => true]) : Material::query()->lockForUpdate()->findOrFail($id);
            if (array_key_exists('parent_id', $data)) {
                $parentId = $data['parent_id'];
                $visited = [];
                while ($parentId !== null) {
                    if ($parentId === $id || isset($visited[$parentId]) || count($visited) >= self::MAX_PARENT_DEPTH) {
                        throw ValidationException::withMessages(['parent_id' => __('Material parents must not form a cycle or exceed 100 levels.')]);
                    }
                    $visited[$parentId] = true;
                    $parent = Material::query()->find($parentId);
                    if ($parent === null) {
                        throw ValidationException::withMessages(['parent_id' => __('The selected parent material is unavailable.')]);
                    }
                    $parentId = $parent->parent_id;
                }
                if ($id !== null && $data['parent_id'] !== null && $data['parent_id'] !== $record->parent_id) {
                    $this->checkSubtreeDepth($id, count($visited));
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

    private function checkSubtreeDepth(string $id, int $depth): void
    {
        $level = [$id];
        while ($level !== []) {
            if ($depth > self::MAX_PARENT_DEPTH) {
                throw ValidationException::withMessages(['parent_id' => __('Material parents must not form a cycle or exceed 100 levels.')]);
            }

            $children = [];
            foreach (array_chunk($level, 500) as $ids) {
                foreach (Material::query()->whereIn('parent_id', $ids)->pluck('id') as $childId) {
                    $children[] = $childId;
                }
            }
            $level = $children;
            $depth++;
        }
    }
}
