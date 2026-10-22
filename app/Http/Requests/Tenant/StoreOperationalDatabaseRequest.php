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
            'copy_mode' => ['nullable', Rule::in(['empty', 'include', 'exclude'])],
            'copy_source' => [Rule::excludeIf(fn () => $this->input('copy_mode') === 'empty'), 'required_if:copy_mode,include,exclude', 'nullable', 'string'],
            'copy_tables' => [Rule::excludeIf(fn () => $this->input('copy_mode') === 'empty'), Rule::requiredIf(fn () => $this->input('copy_mode') === 'include' || (! $this->filled('copy_mode') && $this->filled('copy_source'))), 'array'],
            'copy_tables.*' => ['required', 'distinct', Rule::in(app(\App\Services\Database\OperationalCopyCatalog::class)->tables())],
            'grant_mode' => ['nullable', Rule::in(['creator', 'selected', 'all', 'copy'])],
            'grant_users' => ['required_if:grant_mode,selected', 'array', 'max:1000'],
            'grant_users.*' => ['required', 'string', 'distinct'],
            'grant_source' => ['required_if:grant_mode,copy', 'nullable', 'string'],
        ];
    }
}
