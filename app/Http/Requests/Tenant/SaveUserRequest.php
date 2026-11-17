<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Models\Primary\Permission;
use App\Models\Primary\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class SaveUserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['roles' => $this->input('roles', []), 'permissions' => $this->input('permissions', [])]);
    }

    public function authorize(): bool
    {
        if (! tenant_can('manage-users')) {
            return false;
        }
        if ($this->route('user') !== null) {
            User::findOrFail($this->route('user'));
        }

        return true;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('primary.users', 'email')->ignore($this->route('user'))],
            'phone_number' => ['nullable', 'string', 'max:50'],
            'phone_number_secondary' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:1000'],
            'password' => [$this->isMethod('POST') ? 'required' : 'nullable', 'string', 'max:255', 'confirmed', Password::min(8)],
            'roles' => ['present', 'array', 'max:100'],
            'roles.*' => ['required', 'string', 'distinct', Rule::exists('primary.roles', 'id')],
            'permissions' => ['present', 'array', 'max:200'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::exists('primary.permissions', 'id')->whereIn('name', Permission::NAMES)],
        ];
    }
}
