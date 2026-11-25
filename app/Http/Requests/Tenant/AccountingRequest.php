<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Services\Accounting\AccountingRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class AccountingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ability = $this->route('accountingAbility');
        if ($ability === 'capital.batch') {
            $ability = 'accounting.view';
        }
        if ($ability === 'accounting.post') {
            $kind = $this->input('kind');
            $ability = 'accounting.'.(is_string($kind) ? (AccountingRules::KINDS[$kind] ?? 'invalid') : 'invalid');
        }

        return Gate::forUser($this->user('tenant'))->allows($ability);
    }

    public function rules(): array
    {
        if ($this->isMethod('GET')) {
            return [...AccountingRules::filters(), 'kind' => ['nullable', Rule::in(array_keys(AccountingRules::KINDS))]];
        }

        return match ($this->route('accountingAbility')) {
            'capital.batch' => \App\Services\Accounting\CapitalContributions::rules(),
            'accounting.post' => AccountingRules::entry(), 'accounting.reverse' => AccountingRules::reversal(),
            'accounting.update-capital' => ['name' => ['required', 'string', 'max:255'], 'version' => ['required', 'integer', 'min:0']],
            'budgets.create' => AccountingRules::budget(),
            default => ['version' => ['required', 'integer', 'min:1']],
        };
    }
}
