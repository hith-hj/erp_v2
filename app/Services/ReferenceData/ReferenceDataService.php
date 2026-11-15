<?php

declare(strict_types=1);

namespace App\Services\ReferenceData;

use App\Actions\ReferenceData\ArchiveReferenceRecord;
use App\Actions\ReferenceData\ChangeCurrencyRate;
use App\Actions\ReferenceData\SaveReferenceRecord;
use App\Actions\ReferenceData\SetDefaultCurrency;
use App\Enums\ReferenceResource;
use App\Models\Operational\Currency;
use App\Models\Operational\OperationalModel;
use App\Models\Operational\PartnerType;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use App\Support\TableQuery;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

final class ReferenceDataService
{
    public function paginate(User $actor, ReferenceResource $resource, array $filters): LengthAwarePaginator
    {
        app(OperationalAccess::class)->authorize($actor, $resource->value.'.view');
        $query = ($resource->model())::query();
        if ($resource === ReferenceResource::PARTNERS) {
            $query->with(['types', 'details']);
            $input = \Illuminate\Support\Facades\Validator::make($filters, ['type' => ['nullable', 'ulid']])->validate();
            if (! empty($input['type'])) {
                $query->whereHas('types', fn ($types) => $types->whereKey($input['type']));
            }
        }
        $columns = $resource === ReferenceResource::ACCOUNT_TYPES ? ['name'] : ['name', 'code'];
        $perPage = TableQuery::apply($query, new Request($filters), $columns, [...$columns, 'created_at']);

        return $query->paginate($perPage)->withQueryString();
    }

    public function find(User $actor, ReferenceResource $resource, string $id, string $operation = 'view'): OperationalModel
    {
        app(OperationalAccess::class)->authorize($actor, $resource->value.'.'.$operation);
        $record = ($resource->model())::query()->findOrFail($id);

        return $resource === ReferenceResource::PARTNERS ? $record->load(['types', 'details']) : $record;
    }

    public function formData(User $actor, ReferenceResource $resource, string $operation): array
    {
        app(OperationalAccess::class)->authorize($actor, $resource->value.'.'.$operation);

        return ['types' => $resource === ReferenceResource::PARTNERS ? PartnerType::query()->orderBy('name')->get() : collect()];
    }

    public function save(User $actor, ReferenceResource $resource, array $data, ?string $id = null): OperationalModel
    {
        return app(SaveReferenceRecord::class)->handle($actor, $resource, $data, $id);
    }

    public function archive(User $actor, ReferenceResource $resource, string $id, int $version): void
    {
        app(ArchiveReferenceRecord::class)->handle($actor, $resource, $id, $version);
    }

    public function createBatch(User $actor, ReferenceResource $resource, array $rows): void
    {
        app(\App\Actions\ReferenceData\CreateReferenceBatch::class)->handle($actor, $resource, $rows);
    }

    public function currencies(User $actor): Collection
    {
        app(OperationalAccess::class)->authorize($actor, 'currencies.view');

        return Currency::query()->orderBy('name')->get();
    }

    public function changeRate(User $actor, string $id, array $data): void
    {
        app(ChangeCurrencyRate::class)->handle($actor, $id, $data);
    }

    public function setDefault(User $actor, string $id, array $data): void
    {
        app(SetDefaultCurrency::class)->handle($actor, $id, $data);
    }

    public function materialUnits(User $actor, string $id): array
    {
        app(OperationalAccess::class)->authorize($actor, 'units.view');
        app(OperationalAccess::class)->authorize($actor, 'materials.view');

        return [
            'material' => \App\Models\Operational\Material::query()->findOrFail($id),
            'units' => \App\Models\Operational\Unit::query()->orderBy('name')->get(),
            'mappings' => \App\Models\Operational\MaterialUnit::query()->where('material_id', $id)->get(),
        ];
    }

    public function unitMaterials(User $actor, string $id): LengthAwarePaginator
    {
        app(OperationalAccess::class)->authorize($actor, 'units.view');
        app(OperationalAccess::class)->authorize($actor, 'materials.view');

        return \App\Models\Operational\Unit::query()->findOrFail($id)->materialUnits()
            ->with(['material', 'defaultUnit'])->orderBy('material_id')
            ->paginate(25, ['*'], 'materials_page')->withQueryString();
    }

    public function configureMaterialUnits(User $actor, string $id, array $data): void
    {
        app(\App\Actions\ReferenceData\ConfigureMaterialUnits::class)->handle($actor, $id, $data);
    }

    public function normalizeQuantity(User $actor, string $materialId, string $unitId, string $quantity): string
    {
        app(OperationalAccess::class)->authorize($actor, 'units.view');
        app(OperationalAccess::class)->authorize($actor, 'materials.view');
        \Illuminate\Support\Facades\Validator::make(['quantity' => $quantity], ['quantity' => ['required', 'regex:/^(?:0|[1-9][0-9]{0,11})(?:\\.[0-9]{1,8})?$/']])->validate();
        \App\Models\Operational\Material::query()->findOrFail($materialId);
        $mapping = \App\Models\Operational\MaterialUnit::query()->where('material_id', $materialId)->where('unit_id', $unitId)->firstOrFail();

        // Preserve all product digits; posting callers must validate their destination scale.
        return (string) \Brick\Math\BigDecimal::of($quantity)->multipliedBy($mapping->rate_to_default)->strippedOfTrailingZeros();
    }
}
