<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\Central\Feature;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Central catalogue of features a plan may grant (Spec §5, §28).
 *
 * This is documentation and a validation surface, not a dependency: grants
 * reference a feature by its free-text `key`, so a tenant may hold a grant
 * whose catalogue row no longer exists. That is why `destroy()` is allowed and
 * why the delete screen says what it will not break — the alternative
 * (refusing to delete) would make the catalogue accumulate dead keys nobody can
 * clean up.
 *
 * `key` is the identity of a feature, so it is unique. Renaming it is allowed
 * for the same reason deleting is: the old key stays on the plans that grant
 * it, and those grants keep working.
 */
final class FeatureController extends Controller
{
    public function index(): View
    {
        return view('central.features.index', [
            'features' => Feature::query()->orderBy('key')->get(),
        ]);
    }

    public function create(): View
    {
        return view('central.features.create', [
            'feature' => null,
            'typeOptions' => $this->typeOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $this->validateFeature($request);

        Feature::query()->create($validated);

        return redirect()
            ->route('central.features.index')
            ->with('status', 'Feature "'.$validated['key'].'" added to the catalogue.');
    }

    public function edit(string $feature): View
    {
        return view('central.features.edit', [
            'feature' => Feature::query()->findOrFail($feature),
            'typeOptions' => $this->typeOptions(),
        ]);
    }

    public function update(Request $request, string $feature): RedirectResponse
    {
        $feature = Feature::query()->findOrFail($feature);

        $feature->update($this->validateFeature($request, $feature));

        return redirect()
            ->route('central.features.index')
            ->with('status', 'Feature "'.$feature->key.'" updated.');
    }

    /**
     * Remove a catalogue entry.
     *
     * Grants already recorded against this key keep working — see the class
     * docblock. `unique(key)` is left in place afterwards so the same key can
     * be re-declared with a corrected name.
     */
    public function destroy(string $feature): RedirectResponse
    {
        $feature = Feature::query()->findOrFail($feature);

        $key = $feature->key;

        $feature->delete();

        return redirect()
            ->route('central.features.index')
            ->with('status', 'Feature "'.$key.'" removed from the catalogue. Existing grants still work.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateFeature(Request $request, ?Feature $feature = null): array
    {
        return $request->validate([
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
            'type' => ['required', Rule::in(array_keys($this->typeOptions()))],
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function typeOptions(): array
    {
        return [
            'bool' => 'Capability — on or off',
            'limit' => 'Limit — a ceiling described elsewhere',
            'quota' => 'Quota — a metered allowance',
        ];
    }
}
