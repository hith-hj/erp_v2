<?php

declare(strict_types=1);

namespace App\Actions\ReferenceData;

use App\Models\Operational\Material;
use App\Models\Operational\MaterialUnit;
use App\Models\Operational\Unit;
use App\Models\Primary\User;
use App\Services\ReferenceData\ReferenceDataAccess;
use App\Services\ReferenceData\ReferenceDataRules;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ConfigureMaterialUnits
{
    public function handle(User $actor, string $materialId, array $input): void
    {
        app(ReferenceDataAccess::class)->authorize($actor, 'units.update');
        app(ReferenceDataAccess::class)->authorize($actor, 'materials.update');
        $data = Validator::make($input, ReferenceDataRules::materialUnits())->validate();
        Material::transactional(function () use ($materialId, $data): void {
            $material = Material::query()->lockForUpdate()->findOrFail($materialId);
            $existing = MaterialUnit::withTrashed()->where('material_id', $materialId)->lockForUpdate()->get();
            $rows = collect($data['conversions'])->prepend(['unit_id' => $data['default_unit_id'], 'rate_to_default' => '1']);
            $ids = $rows->pluck('unit_id')->all();
            if (Unit::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->count() !== count($ids)) {
                throw ValidationException::withMessages(['conversions' => __('Select available units.')]);
            }
            // Once used, a material's quantity basis and existing factors are immutable.
            // Additional units may be registered without reinterpreting stored quantities.
            foreach ($existing as $mapping) {
                $replacement = $rows->firstWhere('unit_id', $mapping->unit_id);
                if ($mapping->trashed() || $mapping->default_unit_id !== $data['default_unit_id'] || $replacement === null
                    || ! \Brick\Math\BigDecimal::of($mapping->rate_to_default)->isEqualTo($replacement['rate_to_default'])) {
                    throw ValidationException::withMessages(['default_unit_id' => __('Existing unit conversions cannot be changed or removed. Add a new unit instead.')]);
                }
            }
            $material->saveWithVersion((int) $data['version']);
            foreach ($rows as $row) {
                if (! $existing->contains('unit_id', $row['unit_id'])) {
                    MaterialUnit::create([
                        'material_id' => $materialId, 'unit_id' => $row['unit_id'],
                        'default_unit_id' => $data['default_unit_id'], 'rate_to_default' => $row['rate_to_default'],
                        'default_slot' => $row['unit_id'] === $data['default_unit_id'] ? 1 : null,
                    ]);
                }
            }
        });
    }
}
