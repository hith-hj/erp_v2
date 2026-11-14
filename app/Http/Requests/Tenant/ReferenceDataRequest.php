<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Enums\ReferenceResource;
use App\Services\ReferenceData\ReferenceDataRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class ReferenceDataRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('code'))) {
            $this->merge(['code' => mb_strtoupper(mb_trim($this->input('code')))]);
        }
    }

    public function resource(): ReferenceResource
    {
        return ReferenceResource::from((string) $this->route('referenceResource'));
    }

    public function authorize(): bool
    {
        return Gate::forUser($this->user('tenant'))->allows($this->resource()->value.'.'.($this->isMethod('POST') ? 'create' : 'update'));
    }

    public function rules(): array
    {
        return ReferenceDataRules::rules($this->resource(), $this->route('record'));
    }
}
