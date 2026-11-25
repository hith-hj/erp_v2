<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use Illuminate\Validation\Rule;

final class AccountingRules
{
    public const PROFIT_LOSS = ['sales' => 'Sales', 'sales_returns' => 'Sales returns', 'net_sales' => 'Net sales',
        'opening_inventory' => 'Opening inventory value', 'purchases' => 'Purchases', 'purchase_returns' => 'Purchase returns',
        'net_purchases' => 'Net purchases', 'closing_inventory' => 'Closing inventory value', 'cost_of_goods_sold' => 'Cost of goods sold',
        'gross_profit' => 'Gross profit / loss', 'expense_payments' => 'Expense payments', 'expense_recoveries' => 'Expense recoveries',
        'net_expenses' => 'Net expenses', 'net_profit' => 'Net profit / loss'];

    public const VALUATION_METHODS = ['last' => 'Last material price', 'average' => 'Average material price', 'manual' => 'Manual valuation'];

    public const LABELS = ['allocation' => 'Expense allocation', 'expense-payment' => 'Expense payment', 'expense-receipt' => 'Expense recovery',
        'capital-contribution' => 'Capital contribution', 'capital-withdrawal' => 'Capital withdrawal', 'reversal' => 'Reversal', 'net-expense' => 'Net cash expenses'];

    public const SECTIONS = ['cash' => 'Cash', 'receivables' => 'Receivables', 'vendor_credits' => 'Vendor credits', 'inventory' => 'Inventory valuation',
        'payables' => 'Payables', 'customer_credits' => 'Customer credits', 'capital' => 'Capital',
        'partner_advances_paid' => 'Unallocated partner payments', 'partner_advances_received' => 'Unallocated partner receipts'];

    public const KINDS = ['allocation' => 'allocate', 'expense-payment' => 'pay', 'expense-receipt' => 'receive',
        'capital-contribution' => 'contribute', 'capital-withdrawal' => 'withdraw'];

    public static function amount(bool $zero = false): array
    {
        return ['required', 'string', 'regex:/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,8})?$/D',
            ...($zero ? [] : ['not_regex:/^0(?:\.0+)?$/D'])];
    }

    public static function reversal(): array
    {
        return ['reason' => ['required', 'string', 'max:500'],
            'request_key' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9_-]+$/D']];
    }

    public static function entry(): array
    {
        return [
            'kind' => ['required', Rule::in(array_keys(self::KINDS))],
            'contributor_name' => ['exclude_unless:kind,capital-contribution,capital-withdrawal', 'required', 'string', 'max:255'],
            'expense_id' => ['nullable', 'required_if:kind,allocation,expense-payment,expense-receipt', 'prohibited_if:kind,capital-contribution,capital-withdrawal', 'ulid'],
            'material_id' => ['nullable', 'required_if:kind,allocation', 'prohibited_unless:kind,allocation', 'ulid'],
            'cashier_id' => ['nullable', 'required_unless:kind,allocation', 'prohibited_if:kind,allocation', 'ulid'],
            'currency_id' => ['required', 'ulid'], 'amount' => self::amount(), ...self::reversal(),
        ];
    }

    public static function filters(): array
    {
        return ['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'material_id' => ['nullable', 'ulid'], 'expense_id' => ['nullable', 'ulid'], 'cashier_id' => ['nullable', 'ulid'],
            'search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']];
    }

    public static function budget(): array
    {
        return ['cutoff' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.\App\Support\WorkspaceTime::now()->toDateString()],
            'period_start' => ['required', 'date_format:Y-m-d', 'before_or_equal:cutoff'],
            'opening_valuation_method' => ['required', Rule::in(['same', 'manual']),
                Rule::when(fn ($input) => $input->valuation_method === 'manual', ['not_in:same'])],
            'opening_inventory_value' => ['exclude_unless:opening_valuation_method,manual', ...self::amount(true)],
            'currency_id' => ['required', 'ulid'],
            'valuation_method' => ['required', Rule::in(array_keys(self::VALUATION_METHODS))],
            'inventory_value' => ['exclude_unless:valuation_method,manual', ...self::amount(true)],
            'valuation_note' => ['nullable', 'required_if:valuation_method,manual', 'string', 'max:500'],
            'rates' => ['required', 'array', 'max:1000'], 'rates.*' => self::amount(),
            'request_key' => self::reversal()['request_key']];
    }
}
