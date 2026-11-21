<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class MaterialFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user('tenant'))->allows(match (true) {
            $this->routeIs('tenant.materials.create') => 'materials.create',
            $this->routeIs('tenant.materials.move-form') => 'materials.update',
            default => 'materials.browse',
        });
    }

    public function rules(): array
    {
        return [
            'parent_search' => ['nullable', 'string', 'max:255'],
            'parent_id' => ['nullable', 'ulid'],
            'view' => ['nullable', Rule::in(['tree'])],
        ];
    }
}
