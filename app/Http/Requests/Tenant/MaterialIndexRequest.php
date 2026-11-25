<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class MaterialIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user('tenant'))->allows('materials.browse');
    }

    public function rules(): array
    {
        return [
            'view' => ['nullable', Rule::in(['list', 'tree'])],
            'book_id' => ['nullable', 'ulid'],
            'branch' => ['nullable', 'ulid'],
            'search' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', Rule::in(['name', 'created_at'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', Rule::in([15, 25, 50, 100])],
        ];
    }
}
