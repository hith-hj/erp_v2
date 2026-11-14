<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Enums\ReferenceResource;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class ReferenceIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user('tenant'))->allows($this->route('referenceResource').'.view');
    }

    public function rules(): array
    {
        $resource = ReferenceResource::from((string) $this->route('referenceResource'));
        $sortable = $resource === ReferenceResource::ACCOUNT_TYPES ? ['name', 'created_at'] : ['name', 'code', 'created_at'];

        return [
            'search' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', Rule::in($sortable)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', Rule::in([15, 25, 50, 100])],
            'type' => ['nullable', 'ulid'],
        ];
    }
}
