<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Enums\DatabaseType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveUserDatabasesRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['databases' => $this->input('databases', [])]);
    }

    public function authorize(): bool
    {
        return tenant_can('manage-users');
    }

    public function rules(): array
    {
        $database = fn () => Rule::exists('central.tenant_databases', 'id')
            ->where('tenant_id', tenant()->id)->where('type', DatabaseType::OPERATIONAL->value);

        return [
            'scope' => ['required', 'array', 'min:1', 'max:25'],
            'scope.*' => ['required', 'string', 'distinct', $database()],
            'databases' => ['present', 'array', 'max:25'],
            'databases.*' => ['required', 'string', 'distinct', $database()],
        ];
    }
}
