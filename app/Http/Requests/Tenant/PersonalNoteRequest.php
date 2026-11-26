<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class PersonalNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user('tenant'))->allows('notes.view');
    }

    public function rules(): array
    {
        return ['status' => ['nullable', Rule::in(['active', 'completed', 'cancelled', 'all'])],
            'month' => ['nullable', 'date_format:Y-m'], 'day' => ['nullable', 'date_format:Y-m-d'],
            'page' => ['nullable', 'integer', 'min:1'], 'operation' => ['nullable', Rule::in(['save', 'complete', 'cancel', 'delete'])],
            'name' => ['nullable', 'string', 'max:150'], 'description' => ['nullable', 'string', 'max:5000'], 'reminder_date' => ['nullable', 'date_format:Y-m-d'],
            'version' => ['nullable', 'integer', 'min:1']];
    }
}
