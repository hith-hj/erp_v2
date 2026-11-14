<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class CashIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        $kind = $this->routeIs('tenant.cash-postings.create') ? $this->query('kind', 'deposit') : 'view';

        return is_string($kind) && in_array($kind, ['view', 'deposit', 'withdrawal', 'transfer'], true)
            && Gate::forUser($this->user('tenant'))->allows('cash-postings.'.$kind);
    }

    public function rules(): array
    {
        return [
            'kind' => ['nullable', Rule::in(['deposit', 'withdrawal', 'transfer'])],
            'cashier_id' => ['nullable', 'ulid'],
            'search' => ['nullable', 'string', 'max:255'],
            'destination_search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', Rule::in([15, 25, 50, 100])],
        ];
    }
}
