<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class StockIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ability = $this->routeIs('tenant.stock.create') ? 'stock.'.$this->query('kind', 'receipt') : 'stock.view';

        return Gate::forUser($this->user('tenant'))->allows($ability);
    }

    public function rules(): array
    {
        return [
            'kind' => ['nullable', Rule::in(['receipt', 'withdrawal', 'transfer'])],
            'inventory_id' => ['nullable', 'ulid'],
            'material_id' => ['nullable', 'ulid'],
            'search' => ['nullable', 'string', 'max:255'],
            'per_page' => ['nullable', Rule::in([15, 25, 50, 100])],
        ];
    }
}
