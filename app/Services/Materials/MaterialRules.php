<?php

declare(strict_types=1);

namespace App\Services\Materials;

use Illuminate\Validation\Rule;

final class MaterialRules
{
    public static function record(bool $update = false): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'type' => ['sometimes', Rule::in(['base', 'manufactured'])],
            'is_active' => ['sometimes', 'boolean'],
            'parent_id' => ['nullable', 'ulid', Rule::exists('operational.materials', 'id')->whereNull('deleted_at')],
            ...($update ? ['version' => ['required', 'integer', 'min:0']] : []),
        ];
    }

    public static function move(): array
    {
        $rules = self::record(true);

        return ['parent_id' => ['present', ...$rules['parent_id']], 'version' => $rules['version']];
    }
}
