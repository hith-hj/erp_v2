<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\ManufacturingRequest;
use App\Services\Manufacturing\ManufacturingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

final class ManufacturingController extends Controller
{
    public function index(ManufacturingRequest $request, ManufacturingService $service): View
    {
        return view('tenant.manufacturing.index', $service->index($request->user('tenant'), $request->validated()));
    }

    public function form(ManufacturingRequest $request, ManufacturingService $service): View
    {
        return view('tenant.manufacturing.form', $service->form($request->user('tenant'), $request->route('manufacturingAbility') === 'create-recipe'));
    }

    public function show(ManufacturingRequest $request, ManufacturingService $service): View
    {
        return view('tenant.manufacturing.show', $service->show($request->user('tenant'), $request->route('production')));
    }

    public function recipe(ManufacturingRequest $request, ManufacturingService $service): View
    {
        return view('tenant.manufacturing.recipe', $service->recipe($request->user('tenant'), $request->route('recipe')));
    }

    public function export(ManufacturingRequest $request, ManufacturingService $service): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        return $service->export($request->user('tenant'), $request->validated());
    }

    public function mutate(ManufacturingRequest $request, ManufacturingService $service): RedirectResponse
    {
        $ability = $request->route('manufacturingAbility');
        $actor = $request->user('tenant');
        $data = $request->validated();
        if ($ability === 'create-recipe') {
            $recipe = $service->createRecipe($actor, $data);

            return redirect()->route('tenant.manufacturing.recipes.show', $recipe->id)->with('status', __('Recipe created.'));
        }
        if ($ability === 'delete-recipe') {
            $service->archiveRecipe($actor, $request->route('recipe'), (int) $data['version']);

            return redirect()->route('tenant.manufacturing.index')->with('status', __('Recipe archived.'));
        }
        $run = $ability === 'create' ? $service->create($actor, $data) : $service->change($actor, $request->route('production'), $ability, $data);

        return redirect()->route($ability === 'delete' ? 'tenant.manufacturing.index' : 'tenant.manufacturing.show', $ability === 'delete' ? [] : [$run->id])->with('status', __('Production operation completed.'));
    }
}
