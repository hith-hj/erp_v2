<?php

declare(strict_types=1);

namespace App\Services\ReferenceData;

use App\Enums\ReferenceResource;
use Illuminate\Validation\Rule;

final class ReferenceDataRules
{
    public static function rules(ReferenceResource $resource, ?string $id = null): array
    {
        $model = new ($resource->model());
        $rules = ['name' => ['required', 'string', 'max:255']];
        if ($resource !== ReferenceResource::PARTNERS) {
            $rules['name'][] = Rule::unique('operational.'.$model->getTable(), 'name')->ignore($id);
        }
        if ($resource !== ReferenceResource::ACCOUNT_TYPES) {
            $rules['code'] = ['required', 'string', 'max:32', 'regex:/^[A-Z0-9][A-Z0-9_-]*$/',
                Rule::unique('operational.'.$model->getTable(), 'code')->ignore($id)];
        }
        if ($resource === ReferenceResource::CURRENCIES && $id === null) {
            $rules['rate_to_default'] = self::rate();
        }
        if ($resource === ReferenceResource::PARTNERS) {
            $rules['is_active'] = ['required', 'boolean'];
            $rules['type_ids'] = ['required', 'array', 'min:1', 'max:100'];
            $rules['type_ids.*'] = ['required', 'ulid', 'distinct',
                Rule::exists('operational.partner_types', 'id')->whereNull('deleted_at')];
            $rules['details'] = ['present', 'array:first_name,last_name,email,phone,address,tax_number,notes'];
            foreach (['first_name', 'last_name', 'email', 'phone', 'address', 'tax_number', 'notes'] as $field) {
                $rules['details.'.$field] = ['nullable', 'string', 'max:'.match ($field) {
                    'phone' => 50, 'tax_number' => 100, 'address' => 2000, 'notes' => 4000, default => 255,
                }];
            }
            $rules['details.email'][] = 'email';
        }
        if ($id !== null) {
            $rules['version'] = ['required', 'integer', 'min:1'];
        }

        return $rules;
    }

    public static function rate(): array
    {
        // Plain fixed-point input: no exponents, no floating-point arithmetic.
        return ['required', 'regex:/^(?:0|[1-9][0-9]{0,11})(?:\\.[0-9]{1,8})?$/', 'numeric', 'gt:0'];
    }

    public static function materialUnits(): array
    {
        return [
            'version' => ['required', 'integer', 'min:0'],
            'default_unit_id' => ['required', 'ulid', Rule::exists('operational.units', 'id')->whereNull('deleted_at')],
            'conversions' => ['present', 'array', 'list', 'max:100'],
            'conversions.*' => ['array:unit_id,rate_to_default'],
            'conversions.*.unit_id' => ['required', 'ulid', 'distinct', 'different:default_unit_id', Rule::exists('operational.units', 'id')->whereNull('deleted_at')],
            'conversions.*.rate_to_default' => self::rate(),
        ];
    }
}
