<?php

declare(strict_types=1);

namespace App\Services\Manufacturing;

use App\Services\ReferenceData\ReferenceDataRules;

final class ManufacturingRules
{
    public static function recipe(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'], 'material_id' => ['required', 'ulid'],
            'unit_id' => ['required', 'ulid'], 'output_quantity' => ReferenceDataRules::rate(),
            'request_key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/'],
            'components' => ['required', 'array', 'min:1', 'max:100'],
            'components.*.material_id' => ['required', 'ulid'], 'components.*.inventory_id' => ['required', 'ulid'],
            'components.*.unit_id' => ['required', 'ulid'], 'components.*.currency_id' => ['required', 'ulid'],
            'components.*.quantity' => ReferenceDataRules::rate(),
            'components.*.unit_cost' => ['required', 'string', 'regex:/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,8})?$/D'],
        ];
    }

    public static function draft(): array
    {
        return [
            'recipe_id' => ['required', 'ulid'], 'inventory_id' => ['required', 'ulid'],
            'currency_id' => ['required', 'ulid'], 'quantity' => ReferenceDataRules::rate(),
            'reference' => ['nullable', 'string', 'max:100'], 'note' => ['nullable', 'string', 'max:5000'],
            'request_key' => self::recipe()['request_key'],
        ];
    }

    public static function transition(): array
    {
        return ['version' => ['required', 'integer', 'min:1'], 'reason' => ['nullable', 'string', 'max:500']];
    }
}
