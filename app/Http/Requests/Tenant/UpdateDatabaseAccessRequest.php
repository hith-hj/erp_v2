<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateDatabaseAccessRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // An unchecked set of checkboxes means revoke all grants.
        if (! $this->exists('users')) {
            $this->merge(['users' => []]);
        }
    }

    public function authorize(): bool
    {
        return tenant_can('databases.manage-access');
    }

    public function rules(): array
    {
        return [
            'users' => ['present', 'array', 'max:1000'],
            'scope' => ['sometimes', 'array', 'max:25'],
            'scope.*' => ['required', 'string', 'distinct', Rule::exists('primary.users', 'id')],
            'users.*' => ['required', 'string', 'distinct', Rule::exists('primary.users', 'id')],
            'grant_mode' => ['sometimes', Rule::in(['selected', 'all', 'copy'])],
            'grant_users' => ['required_if:grant_mode,selected', 'array', 'max:1000'],
            'grant_users.*' => ['required', 'string', 'distinct'],
            'grant_source' => ['required_if:grant_mode,copy', 'nullable', 'string'],
        ];
    }
}
