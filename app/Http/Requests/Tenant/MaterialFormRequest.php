<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class MaterialFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user('tenant'))->allows($this->routeIs('tenant.materials.create') ? 'materials.create' : 'materials.browse');
    }

    public function rules(): array
    {
        return ['parent_search' => ['nullable', 'string', 'max:255']];
    }
}
