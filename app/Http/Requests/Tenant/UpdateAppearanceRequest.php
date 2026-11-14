<?php

declare(strict_types=1);

namespace App\Http\Requests\Tenant;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Persist the tenant's appearance settings.
 *
 * The colour is validated to a `#rrggbb` hex value here and re-validated again
 * by the `tenant_primary_color()` helper before it reaches the page's CSS — a
 * stored setting is data, and data outlives the form that wrote it.
 */
final class UpdateAppearanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return tenant_can('settings.update');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'primary_color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ];
    }

    public function primaryColor(): string
    {
        return (string) $this->input('primary_color');
    }
}
