<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Models\Operational\Inventory;
use App\Models\Primary\User;
use App\Services\Inventory\InventoryRules;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class SaveInventory
{
    public function handle(User $actor, array $input, ?string $id = null): Inventory
    {
        app(OperationalAccess::class)->authorize($actor, 'inventories.'.($id === null ? 'create' : 'update'));
        $data = Validator::make($input, InventoryRules::record($id))->validate();
        try {
            return Inventory::transactional(function () use ($data, $id, $actor): Inventory {
                Inventory::query()->orderBy('id')->lockForUpdate()->first();
                $record = $id === null ? new Inventory : Inventory::query()->lockForUpdate()->findOrFail($id);
                if ($record->is_default && ! $data['is_active']) {
                    throw ValidationException::withMessages(['is_active' => __('The default inventory must remain active.')]);
                }
                $record->fill(['name' => $data['name'], 'is_active' => $data['is_active']]);
                if ($id === null) {
                    $record->created_by_user_id = $actor->id;
                    if ($data['is_active'] && ! Inventory::query()->where('default_slot', 1)->exists()) {
                        $record->default_slot = 1;
                    }
                    $record->save();
                } else {
                    $record->saveWithVersion((int) $data['version']);
                }

                return $record;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('Inventory data changed. Reload and try again.')]);
        }
    }
}
