<?php

declare(strict_types=1);

namespace App\Services\Auth;

use Illuminate\Validation\Rules\Password;

final class PasswordChangeRules
{
    public static function rules(): array
    {
        return [
            'current_password' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'max:255', 'confirmed', 'different:current_password', Password::min(8)],
            'password_confirmation' => ['required', 'string', 'max:255'],
        ];
    }
}
