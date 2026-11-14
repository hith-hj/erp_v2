<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The material form, shared by create and edit (Spec §25).
 */
abstract class MaterialRequest extends FormRequest
{
    final public function authorize(): bool
    {
        return \Illuminate\Support\Facades\Gate::forUser($this->user('tenant'))->allows('materials.'.($this->isMethod('POST') ? 'create' : 'update'));
    }

    /**
     * @return array<string, mixed>
     */
    final public function rules(): array
    {
        return \App\Services\Materials\MaterialRules::record(! $this->isMethod('POST'));
    }

    /**
     * @return array<string, mixed>
     */
    final public function materialAttributes(): array
    {
        return $this->validated();
    }
}
