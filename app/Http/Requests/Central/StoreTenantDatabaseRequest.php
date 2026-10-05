<?php

declare(strict_types=1);

namespace App\Http\Requests\Central;

use App\Enums\DatabaseDriver;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Provision one more operational database for a tenant.
 *
 * Only the *shape* of the choice is validated here: the plan caps, the
 * default-flag bookkeeping and the provisioning itself belong to
 * {@see \App\Actions\Databases\AddOperationalDatabase}, which is the only thing
 * that may create the row.
 */
final class StoreTenantDatabaseRequest extends FormRequest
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
            'driver' => ['nullable', Rule::enum(DatabaseDriver::class)],
            'name' => ['nullable', 'string', 'max:255'],
            'is_default' => ['nullable', 'boolean'],
        ];
    }

    /**
     * The requested driver.
     *
     * `Rule::enum` validates the value but the validator still hands back the
     * raw string, so it has to be converted explicitly — and an absent choice
     * means the cheapest driver that always works.
     */
    public function driver(): DatabaseDriver
    {
        $driver = $this->input('driver');

        return is_string($driver) && $driver !== ''
            ? DatabaseDriver::from($driver)
            : DatabaseDriver::SQLITE;
    }

    public function name(): ?string
    {
        $name = $this->input('name');

        return is_string($name) && $name !== '' ? $name : null;
    }

    public function isDefault(): bool
    {
        return $this->boolean('is_default');
    }
}
