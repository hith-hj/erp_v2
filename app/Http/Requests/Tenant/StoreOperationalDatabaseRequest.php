<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Enums\DatabaseDriver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreOperationalDatabaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return tenant_can('manage-databases');
    }

    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:255', Rule::unique('central.tenant_databases', 'name')->where('tenant_id', tenant()?->id)],
            'driver' => ['required', Rule::enum(DatabaseDriver::class)],
            'is_default' => ['nullable', 'boolean'],
        ];
    }
}
