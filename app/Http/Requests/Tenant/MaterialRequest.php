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
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    final public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    final public function materialAttributes(): array
    {
        return [
            'name' => (string) $this->input('name'),
            'description' => $this->input('description'),
        ];
    }
}
