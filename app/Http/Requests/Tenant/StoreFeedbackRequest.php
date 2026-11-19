<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreFeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('tenant')?->can('feedback.create') ?? false;
    }

    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(['bug', 'suggestion'])],
            'subject' => ['required', 'string', 'max:160'],
            'description' => ['required', 'string', 'max:10000'],
        ];
    }
}
