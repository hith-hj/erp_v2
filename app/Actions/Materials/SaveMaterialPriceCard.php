<?php

declare(strict_types=1);

namespace App\Actions\Materials;

use App\Models\Operational\Currency;
use App\Models\Operational\Material;
use App\Models\Operational\MaterialPriceCard;
use App\Models\Operational\MaterialUnit;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class SaveMaterialPriceCard
{
    public static function rules(bool $existing = false): array
    {
        return ['name' => ['required', 'string', 'max:255'],
            'price' => ['required', 'string', 'regex:'.\App\Services\Finance\CustomerCatalogue::PRICE_PATTERN],
            'currency_id' => ['required', 'ulid'], 'unit_id' => ['required', 'ulid'], 'is_active' => ['required', 'boolean'],
            ...($existing ? ['version' => ['required', 'integer', 'min:1']] : [])];
    }

    public function handle(User $actor, string $materialId, array $input, ?string $id = null, bool $delete = false): void
    {
        app(OperationalAccess::class)->authorize($actor, 'materials.view');
        app(OperationalAccess::class)->authorize($actor, 'material-prices.'.($delete ? 'delete' : ($id === null ? 'create' : 'update')));
        $data = Validator::make($input, $delete ? ['version' => ['required', 'integer', 'min:1']] : self::rules($id !== null))->validate();
        MaterialPriceCard::transactional(function () use ($actor, $materialId, $data, $id, $delete): void {
            $material = Material::query()->lockForUpdate()->findOrFail($materialId);
            $card = $id === null ? new MaterialPriceCard(['material_id' => $materialId])
                : MaterialPriceCard::query()->where('material_id', $materialId)->lockForUpdate()->findOrFail($id);
            if ($delete) {
                $card->saveWithVersion((int) $data['version']);
                $card->delete();

                return;
            }
            if (! $material->is_active) {
                throw ValidationException::withMessages(['record' => __('The material must be active.')]);
            }
            Currency::query()->findOrFail($data['currency_id']);
            MaterialUnit::query()->where('material_id', $materialId)->where('unit_id', $data['unit_id'])->whereHas('unit')->firstOrFail();
            $card->fill(\Illuminate\Support\Arr::except($data, ['version']));
            if ($id === null) {
                $card->created_by_user_id = $actor->id;
                $card->save();
            } else {
                $card->saveWithVersion((int) $data['version']);
            }
        });
    }
}
