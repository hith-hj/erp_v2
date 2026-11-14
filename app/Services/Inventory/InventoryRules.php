<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Services\ReferenceData\ReferenceDataRules;
use Illuminate\Validation\Rule;

final class InventoryRules
{
    public static function record(?string $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('operational.inventories', 'name')->ignore($id)],
            'is_active' => ['required', 'boolean'],
            ...($id === null ? [] : ['version' => ['required', 'integer', 'min:1']]),
        ];
    }

    public static function movement(): array
    {
        return [
            'kind' => ['required', Rule::in(['receipt', 'withdrawal', 'transfer'])],
            'inventory_id' => ['required', 'ulid'],
            'destination_id' => ['nullable', 'required_if:kind,transfer', 'prohibited_unless:kind,transfer', 'ulid', 'different:inventory_id'],
            'material_id' => ['required', 'ulid'],
            'unit_id' => ['required', 'ulid'],
            'quantity' => ReferenceDataRules::rate(),
            'reason' => ['required', 'string', 'max:500'],
            'request_key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/'],
        ];
    }
}
