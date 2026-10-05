<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Credentials posted to either login screen.
 *
 * The same shape serves the central and the tenant guard, so the rules are
 * declared once. Authorisation is deliberately always true: an unauthenticated
 * visitor is exactly who this request is for, and a bad credential must come
 * back as a validation error on `email` — never as a 403.
 */
final class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * @return array{email: string, password: string}
     */
    public function credentials(): array
    {
        /** @var array{email: string, password: string} $validated */
        $validated = $this->validated();

        return $validated;
    }

    public function remember(): bool
    {
        return $this->boolean('remember');
    }
}
