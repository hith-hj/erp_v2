<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class ArchiveMaterialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user('tenant'))->allows('materials.delete');
    }

    public function rules(): array
    {
        return ['version' => ['required', 'integer', 'min:0']];
    }
}
