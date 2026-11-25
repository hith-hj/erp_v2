<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Services\Manufacturing\ManufacturingRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class ManufacturingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user('tenant'))->allows('manufacturing.'.$this->route('manufacturingAbility'));
    }

    public function rules(): array
    {
        if ($this->isMethod('GET')) {
            return [
                'search' => ['nullable', 'string', 'max:100'],
                'status' => ['nullable', Rule::in(['draft', 'posted', 'reversed'])],
                'tab' => ['nullable', Rule::in(['runs', 'recipes'])],
                'page' => ['nullable', 'integer', 'min:1'],
                'recipes_page' => ['nullable', 'integer', 'min:1'],
            ];
        }

        return match ($this->route('manufacturingAbility')) {
            'create-recipe' => ManufacturingRules::recipe(), 'create' => ManufacturingRules::draft(),
            default => ManufacturingRules::transition(),
        };
    }
}
