<?php

declare(strict_types=1);

namespace App\Services\Materials;

use App\Actions\Materials\DeleteMaterial;
use App\Actions\Materials\SaveMaterial;
use App\Models\Operational\Material;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Support\Collection;

final class MaterialService
{
    public function index(User $actor, array $filters = []): array
    {
        app(OperationalAccess::class)->authorize($actor, 'materials.view');

        if (! empty($filters['book_id'])) {
            app(OperationalAccess::class)->authorize($actor, 'material-books.view');
            \App\Models\Operational\MaterialBook::query()->findOrFail($filters['book_id']);
        }
        $reader = app(MaterialReader::class);
        $treeView = ($filters['view'] ?? null) === 'tree';
        $data = $treeView ? $reader->tree($filters) : ['materials' => $reader->paginate($filters)];

        return $data + ['materialBooks' => \Illuminate\Support\Facades\Gate::forUser($actor->fresh())->allows('material-books.view') ? \App\Models\Operational\MaterialBook::query()->orderBy('name')->pluck('name', 'id') : collect(), 'treeView' => $treeView, 'operationalDatabase' => operationalDatabase()];
    }

    public function form(User $actor, ?string $id = null, array $filters = []): array
    {
        app(OperationalAccess::class)->authorize($actor, $id === null ? 'materials.create' : ('materials.view'));

        $material = $id === null ? null : app(MaterialReader::class)->findOrFail($id);
        $selectedParent = $id === null && isset($filters['parent_id'])
            ? Material::query()->findOrFail($filters['parent_id'])
            : $material?->parent;
        $parents = $id === null || \Illuminate\Support\Facades\Gate::forUser($actor->fresh())->allows('materials.update')
            ? $this->parentOptions($id, $selectedParent, $filters)
            : collect();

        $allocationChoices = $id !== null && \Illuminate\Support\Facades\Gate::forUser($actor->fresh())->allows('accounting.allocate')
            ? app(\App\Services\Accounting\MaterialCosts::class)->choices($actor) : [];

        return $allocationChoices + [
            'material' => $material,
            'bookChoices' => $id !== null && \Illuminate\Support\Facades\Gate::forUser($actor->fresh())->allows('material-books.view') ? \App\Models\Operational\MaterialBook::query()->orderBy('name')->pluck('name', 'id') : collect(),
            'selectedBooks' => $material?->books()->pluck('material_books.id')->all() ?? [],
            'parents' => $parents,
            'selectedParent' => $selectedParent,
            'materialCosts' => $id !== null && \Illuminate\Support\Facades\Gate::forUser($actor->fresh())->allows('accounting.view')
                ? app(\App\Services\Accounting\MaterialCosts::class)->summary($actor, $id) : null,
            'operationalDatabase' => operationalDatabase(),
        ];
    }

    public function moveForm(User $actor, string $id, array $filters): array
    {
        app(OperationalAccess::class)->authorize($actor, 'materials.update');
        $material = app(MaterialReader::class)->findOrFail($id);
        $parents = $this->parentOptions($id, $material->parent, $filters);

        return compact('material', 'parents');
    }

    public function move(User $actor, string $id, array $input): Material
    {
        return app(SaveMaterial::class)->move($actor, $id, $input);
    }

    public function save(User $actor, array $data, ?string $id = null): Material
    {
        return app(SaveMaterial::class)->handle($actor, $data, $id);
    }

    public function archive(User $actor, string $id, int $version): void
    {
        app(DeleteMaterial::class)->handle($actor, $id, $version);
    }

    private function parentOptions(?string $id, ?Material $selected, array $filters): Collection
    {
        $parents = Material::query()->when($id !== null, fn ($query) => $query->whereKeyNot($id))
            ->when(filled($filters['parent_search'] ?? null), fn ($query) => $query->where('name', 'like', '%'.$filters['parent_search'].'%'))
            ->orderBy('name')->orderBy('id')->limit(50)->get(['id', 'name']);
        if ($selected !== null && ! $selected->trashed() && ! $parents->contains('id', $selected->id)) {
            $parents->push($selected);
        }

        return $parents;
    }
}
