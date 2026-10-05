<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Select an operational database for the current session (Spec §16).
 *
 * Only the *shape* of the identifier is validated here. Whether it resolves to
 * a database this tenant owns, of the operational type, in `active` status, and
 * one this user is explicitly granted is a domain question answered by
 * {@see \App\Actions\Databases\SelectOperationalDatabase} — a request must never
 * be able to assert any of that.
 */
final class SelectOperationalDatabaseRequest extends FormRequest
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
            'database' => ['required', 'string', 'max:64'],
        ];
    }

    public function databaseId(): string
    {
        return (string) $this->input('database');
    }
}
