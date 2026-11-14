<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Services\Finance\FinanceRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class CashPostingRequest extends FormRequest
{
    public function authorize(): bool
    {
        $kind = $this->route('posting') === null ? $this->input('kind') : 'reverse';

        return is_string($kind) && in_array($kind, ['deposit', 'withdrawal', 'transfer', 'reverse'], true)
            && Gate::forUser($this->user('tenant'))->allows('cash-postings.'.$kind);
    }

    public function rules(): array
    {
        return $this->route('posting') === null ? FinanceRules::posting() : FinanceRules::reversal();
    }
}
