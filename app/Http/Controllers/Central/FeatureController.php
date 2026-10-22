<?php

declare(strict_types=1);

namespace App\Http\Controllers\Central;

use App\Actions\Features\CreateFeature;
use App\Actions\Features\DeleteFeature;
use App\Actions\Features\UpdateFeature;
use App\Http\Controllers\Controller;
use App\Http\Requests\Central\FeatureRequest;
use App\Models\Central\Feature;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Central catalogue of features a plan may grant (Spec §5, §28).
 *
 * This is documentation and a validation surface, not a dependency: grants
 * reference a feature by its free-text `key`, so a tenant may hold a grant whose
 * catalogue row no longer exists. That is why {@see DeleteFeature} is allowed
 * and why the delete screen says what it will not break — refusing to delete
 * would make the catalogue accumulate dead keys nobody can clean up.
 *
 * `key` is the identity of a feature, so it is unique. Renaming it is allowed
 * for the same reason deleting is: the old key stays on the plans that grant it,
 * and those grants keep working.
 */
final class FeatureController extends Controller
{
    public function index(): View
    {
        $query = Feature::query();
        $perPage = \App\Support\TableQuery::apply($query, request(), ['key', 'name', 'description'], ['key', 'name', 'type'], 'key');

        return view('central.features.index', [
            'features' => $query->paginate($perPage)->withQueryString(),
        ]);
    }

    public function create(): View
    {
        return view('central.features.create', [
            'feature' => null,
            'typeOptions' => FeatureRequest::typeOptions(),
        ]);
    }

    public function edit(Feature $feature): View
    {
        return view('central.features.edit', [
            'feature' => $feature,
            'typeOptions' => FeatureRequest::typeOptions(),
        ]);
    }

    public function store(FeatureRequest $request, CreateFeature $create): RedirectResponse
    {
        $feature = $create->handle($request->featureAttributes());

        return redirect()
            ->route('central.features.index')
            ->with('status', __('Feature ":key" added to the catalogue.', ['key' => $feature->key]));
    }

    public function update(FeatureRequest $request, Feature $feature, UpdateFeature $update): RedirectResponse
    {
        $update->handle($feature, $request->featureAttributes());

        return redirect()
            ->route('central.features.index')
            ->with('status', __('Feature ":key" updated.', ['key' => $feature->key]));
    }

    /**
     * Remove a catalogue entry. Existing grants still work — see
     * {@see DeleteFeature}.
     */
    public function destroy(Feature $feature, DeleteFeature $delete): RedirectResponse
    {
        $key = $delete->handle($feature);

        return redirect()
            ->route('central.features.index')
            ->with('status', __('Feature ":key" removed from the catalogue. Existing grants still work.', ['key' => $key]));
    }
}
