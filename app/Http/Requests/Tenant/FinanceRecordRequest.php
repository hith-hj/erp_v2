<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Services\Finance\FinanceRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class FinanceRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user('tenant'))->allows($this->route('financeResource').'.'.($this->route('record') === null ? 'create' : 'update'));
    }

    public function rules(): array
    {
        return $this->route('financeResource') === 'accounts' ? FinanceRules::account($this->route('record')) : FinanceRules::cashier($this->route('record'));
    }
}
