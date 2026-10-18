<?php

declare(strict_types=1);

namespace App\Http\Requests\Central;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateTenantAdminRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('central') !== null;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['nullable', 'string', 'min:12', 'confirmed'],
        ];
    }
}
