<?php

declare(strict_types=1);

namespace App\Services\Partners;

use App\Services\Accounting\AccountingRules;

final class PartnerFinanceRules
{
    public static function entry(): array
    {
        return ['kind' => ['required', 'in:receipt,payment'], 'partner_id' => ['required', 'ulid'],
            'role' => ['required', 'in:customer,vendor'], 'cashier_id' => ['required', 'ulid'],
            'currency_id' => ['required', 'ulid'], 'amount' => AccountingRules::amount(),
            'rate' => ['nullable', 'string', 'regex:/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,8})?$/D', 'not_regex:/^0(?:\.0+)?$/D'],
            ...AccountingRules::reversal()];
    }

    public static function filters(): array
    {
        return ['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'currency_id' => ['nullable', 'ulid'], 'role' => ['nullable', 'in:customer,vendor'],
            'documents_page' => ['nullable', 'integer', 'min:1'], 'cash_page' => ['nullable', 'integer', 'min:1'],
            'payments_page' => ['nullable', 'integer', 'min:1'], 'returns_page' => ['nullable', 'integer', 'min:1'],
            'credits_page' => ['nullable', 'integer', 'min:1']];
    }
}
