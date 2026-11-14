<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Enums\ReferenceResource;
use App\Services\ReferenceData\ReferenceDataRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class BatchReferenceRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $rows = $this->input('rows');
        if (is_array($rows)) {
            foreach ($rows as &$row) {
                if (is_array($row) && is_string($row['code'] ?? null)) {
                    $row['code'] = mb_strtoupper(mb_trim($row['code']));
                }
            }
            $this->merge(['rows' => $rows]);
        }
    }

    public function resource(): ReferenceResource
    {
        return ReferenceResource::from((string) $this->route('referenceResource'));
    }

    public function authorize(): bool
    {
        return $this->resource() !== ReferenceResource::CURRENCIES
            && Gate::forUser($this->user('tenant'))->allows($this->resource()->value.'.create');
    }

    public function rules(): array
    {
        $rules = ['rows' => ['required', 'array', 'list', 'min:1', 'max:25']];
        foreach (ReferenceDataRules::rules($this->resource()) as $field => $fieldRules) {
            if ($field === 'type_ids.*') {
                // A nested wildcard's distinct rule spans the entire batch.
                // Scope it to each partner so two partners can share a type.
                $rows = $this->input('rows');
                for ($index = 0; $index < min(is_array($rows) ? count($rows) : 0, 25); $index++) {
                    $rules['rows.'.$index.'.'.$field] = $fieldRules;
                }
            } else {
                $rules['rows.*.'.$field] = $fieldRules;
            }
        }

        return $rules;
    }
}
