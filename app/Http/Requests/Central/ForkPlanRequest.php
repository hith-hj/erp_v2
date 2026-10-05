<?php

declare(strict_types=1);

namespace App\Http\Requests\Central;

use App\Models\Central\Plan;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Deep-clone a plan template into a new one.
 *
 * The inputs are prefixed (`fork_name` / `fork_slug`) so a failed fork cannot
 * refill the edit form's own `name` / `slug` inputs on the way back — the two
 * forms share a URL and an error redirect.
 */
final class ForkPlanRequest extends FormRequest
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
            'fork_name' => ['required', 'string', 'max:255'],
            'fork_slug' => [
                'required', 'string', 'max:64',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique(Plan::class, 'slug'),
            ],
        ];
    }

    public function name(): string
    {
        return (string) $this->input('fork_name');
    }

    public function slug(): string
    {
        return (string) $this->input('fork_slug');
    }
}
