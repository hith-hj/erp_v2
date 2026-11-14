<?php

declare(strict_types=1);

namespace App\Services\Materials;

use App\Actions\Materials\DeleteMaterial;
use App\Actions\Materials\SaveMaterial;
use App\Models\Operational\Material;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;

final class MaterialService
{
    public function index(User $actor, array $filters = []): array
    {
        app(OperationalAccess::class)->authorize($actor, \Illuminate\Support\Facades\Gate::forUser($actor->fresh())->allows('materials.view') ? 'materials.view' : 'accounts.view');

        return ['materials' => app(MaterialReader::class)->paginate($filters), 'operationalDatabase' => operationalDatabase()];
    }

    public function form(User $actor, ?string $id = null, array $filters = []): array
    {
        app(OperationalAccess::class)->authorize($actor, $id === null ? 'materials.create' : (\Illuminate\Support\Facades\Gate::forUser($actor->fresh())->allows('materials.view') ? 'materials.view' : 'accounts.view'));

        $material = $id === null ? null : app(MaterialReader::class)->findOrFail($id);
        $parents = $id === null || \Illuminate\Support\Facades\Gate::forUser($actor->fresh())->allows('materials.update')
            ? Material::query()->when($id !== null, fn ($query) => $query->whereKeyNot($id))
                ->when(! empty($filters['parent_search']), fn ($query) => $query->where('name', 'like', '%'.$filters['parent_search'].'%'))
                ->orderBy('name')->limit(50)->get(['id', 'name'])
            : collect();
        if ($material?->parent !== null && ! $parents->contains('id', $material->parent_id)) {
            $parents->push($material->parent);
        }

        return [
            'material' => $material,
            'parents' => $parents,
            'costAccounts' => $id !== null && \Illuminate\Support\Facades\Gate::forUser($actor->fresh())->allows('accounts.view')
                ? app(\App\Services\Finance\FinanceService::class)->materialAccounts($actor, $id)
                : null,
            'operationalDatabase' => operationalDatabase(),
        ];
    }

    public function save(User $actor, array $data, ?string $id = null): Material
    {
        return app(SaveMaterial::class)->handle($actor, $data, $id);
    }

    public function archive(User $actor, string $id, int $version): void
    {
        app(DeleteMaterial::class)->handle($actor, $id, $version);
    }
}
