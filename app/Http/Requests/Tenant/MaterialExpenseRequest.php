<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Services\Accounting\AccountingRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class MaterialExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $gate = Gate::forUser($this->user('tenant'));

        return $gate->allows('materials.view') && $gate->allows('accounting.allocate');
    }

    public function rules(): array
    {
        return [
            'expense_id' => ['required', 'ulid'], 'currency_id' => ['required', 'ulid'],
            'amount' => AccountingRules::amount(), ...AccountingRules::reversal(),
        ];
    }
}
