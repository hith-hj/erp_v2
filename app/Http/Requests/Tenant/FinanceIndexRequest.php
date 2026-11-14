<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class FinanceIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user('tenant'))->allows($this->route('financeResource').'.'.$this->route('financeAbility'));
    }

    public function rules(): array
    {
        return [
            'material_id' => ['nullable', 'ulid'],
            'search' => ['nullable', 'string', 'max:255'],
            'reference_search' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', Rule::in(['name', 'created_at'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', Rule::in([15, 25, 50, 100])],
        ];
    }
}
