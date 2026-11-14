<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Models\Primary\Permission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveRoleRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $name = $this->input('name');
        $this->merge(['name' => is_string($name) ? mb_strtolower(mb_trim($name)) : $name, 'permissions' => $this->input('permissions', [])]);
    }

    public function authorize(): bool
    {
        return tenant_can('manage-users');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_-]*$/', 'not_in:admin', Rule::unique('primary.roles', 'name')->ignore($this->route('role'))],
            'permissions' => ['present', 'array', 'max:200'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::exists('primary.permissions', 'id')->whereIn('name', Permission::NAMES)],
        ];
    }
}
