<?php

declare(strict_types=1);

namespace App\Http\Requests\Central;

use App\Models\Central\Feature;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add or edit a row of the feature catalogue (Spec §5, §28).
 *
 * This is documentation and a validation surface, not a dependency: grants
 * reference a feature by its free-text `key`, so a tenant may hold a grant whose
 * catalogue row no longer exists. That is why `key` is unique but renaming it is
 * allowed — the old key stays on the plans that grant it, and those grants keep
 * working.
 */
final class FeatureRequest extends FormRequest
{
    /**
     * @return array<string, string>
     */
    public static function typeOptions(): array
    {
        return [
            'bool' => __('Capability — on or off'),
            'limit' => __('Limit — a ceiling described elsewhere'),
            'quota' => __('Quota — a metered allowance'),
        ];
    }

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $feature = $this->feature();

        return [
            'key' => [
                $feature === null ? 'required' : 'sometimes',
                'string',
                'max:191',
                // Dotted namespaces are the convention (`reporting.export`),
                // which is why the key is a regex rather than a slug.
                'regex:/^[a-z0-9]+(?:[._-][a-z0-9]+)*$/',
                Rule::unique(Feature::class, 'key')->ignore($feature?->id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
            'type' => ['required', Rule::in(array_keys(self::typeOptions()))],
        ];
    }

    /**
     * The catalogue attributes to write.
     *
     * `key` is only included when the form actually sent one: it is
     * `sometimes`-validated, so a submit that omits it is a rename-free edit
     * and must not blank the existing key.
     *
     * @return array<string, string|null>
     */
    public function featureAttributes(): array
    {
        $key = $this->input('key');

        return [
            ...(is_string($key) && $key !== '' ? ['key' => $key] : []),
            'name' => (string) $this->input('name'),
            'description' => $this->input('description'),
            'type' => (string) $this->input('type'),
        ];
    }

    private function feature(): ?Feature
    {
        $feature = $this->route('feature');

        return $feature instanceof Feature ? $feature : null;
    }
}
