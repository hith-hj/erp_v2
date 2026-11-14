<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Services\ReferenceData\ReferenceDataRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class ConfigureMaterialUnitsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $rows = $this->input('conversions', []);
        if (is_array($rows)) {
            $this->merge(['conversions' => array_values(array_filter($rows, fn ($row): bool => ! is_array($row)
                || ! empty($row['unit_id']) || ! empty($row['rate_to_default'])))]);
        }
    }

    public function authorize(): bool
    {
        return Gate::forUser($this->user('tenant'))->allows('units.update')
            && Gate::forUser($this->user('tenant'))->allows('materials.update');
    }

    public function rules(): array
    {
        return ReferenceDataRules::materialUnits();
    }
}
