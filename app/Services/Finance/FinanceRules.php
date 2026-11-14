<?php

declare(strict_types=1);

namespace App\Services\Finance;

use Illuminate\Validation\Rule;

final class FinanceRules
{
    public static function cashier(?string $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255', Rule::unique('operational.cashiers', 'name')->ignore($id)],
            'currency_id' => ['required', 'ulid'],
            'is_active' => ['required', 'boolean'],
            ...($id === null ? [] : ['version' => ['required', 'integer', 'min:1']]),
        ];
    }

    public static function account(?string $id = null): array
    {
        return [
            'material_id' => ['required', 'ulid'],
            'account_type_id' => ['required', 'ulid'],
            'is_active' => ['required', 'boolean'],
            ...($id === null ? [] : ['version' => ['required', 'integer', 'min:1']]),
        ];
    }

    public static function reversal(): array
    {
        return [
            'reason' => ['required', 'string', 'max:500'],
            'request_key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/'],
        ];
    }

    public static function posting(): array
    {
        return [
            'kind' => ['required', Rule::in(['deposit', 'withdrawal', 'transfer'])],
            'cashier_id' => ['required', 'ulid'],
            'destination_id' => ['nullable', 'required_if:kind,transfer', 'prohibited_unless:kind,transfer', 'ulid', 'different:cashier_id'],
            // 16 integral and 8 fractional digits. No floats, exponents or silent rounding.
            'amount' => ['required', 'string', 'regex:/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,8})?$/', 'not_regex:/^0(?:\.0+)?$/'],
            ...self::reversal(),
        ];
    }
}
