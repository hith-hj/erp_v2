<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use App\Services\Auth\PasswordChangeRules;
use Illuminate\Foundation\Http\FormRequest;

final class ChangeOwnPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('tenant')?->is_active === true;
    }

    public function rules(): array
    {
        return PasswordChangeRules::rules();
    }
}
