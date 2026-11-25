<?php

declare(strict_types=1);

namespace App\Services\Materials;

use App\Models\Operational\Material;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;

final class MaterialCatalogue
{
    public function prices(User $actor, string $id, ?string $editingId = null): array
    {
        app(OperationalAccess::class)->authorize($actor, 'materials.view');
        app(OperationalAccess::class)->authorize($actor, 'material-prices.view');
        $material = Material::query()->findOrFail($id);

        return ['editingCard' => $editingId === null ? null : \App\Models\Operational\MaterialPriceCard::query()->where('material_id', $id)->findOrFail($editingId), 'material' => $material, 'cards' => \App\Models\Operational\MaterialPriceCard::query()->where('material_id', $id)->with(['unit', 'currency'])->orderBy('name')->paginate(25)->withQueryString(),
            'currencies' => \App\Models\Operational\Currency::query()->orderBy('code')->pluck('code', 'id'),
            'units' => $material->unitMappings()->whereHas('unit')->with('unit')->get()->mapWithKeys(fn ($mapping) => [$mapping->unit_id => $mapping->unit->name.' · '.$mapping->unit->code])];
    }

    public function savePrice(User $actor, string $material, array $input, ?string $card = null, bool $delete = false): void
    {
        app(\App\Actions\Materials\SaveMaterialPriceCard::class)->handle($actor, $material, $input, $card, $delete);
    }

    public function assignBooks(User $actor, string $material, array $input): void
    {
        app(\App\Actions\Materials\AssignMaterialBooks::class)->handle($actor, $material, $input);
    }
}
