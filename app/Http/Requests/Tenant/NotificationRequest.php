<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class NotificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::forUser($this->user('tenant'))->allows('notifications.view');
    }

    public function rules(): array
    {
        return ['filter' => ['nullable', Rule::in(['all', 'unread'])]];
    }
}
