<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Services\ReferenceData\ReferenceDataRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class CurrencyOperationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user('tenant'))->allows('currencies.'.$this->route('currencyOperation'));
    }

    public function rules(): array
    {
        return $this->route('currencyOperation') === 'change-rate'
            ? ['rate_to_default' => ReferenceDataRules::rate(), 'version' => ['required', 'integer', 'min:1']]
            : [
                'rates' => ['required', 'array', 'min:1'],
                'rates.*' => ['required', 'array:rate,version'],
                'rates.*.rate' => ReferenceDataRules::rate(),
                'rates.*.version' => ['required', 'integer', 'min:1'],
            ];
    }
}
