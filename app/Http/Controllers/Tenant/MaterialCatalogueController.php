<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Requests\Tenant\MaterialCatalogueRequest;
use App\Services\Materials\MaterialCatalogue;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class MaterialCatalogueController
{
    public function prices(MaterialCatalogueRequest $request, string $material, MaterialCatalogue $catalogue): View
    {
        return view('tenant.materials.price-cards', $catalogue->prices($request->user('tenant'), $material, $request->validated('edit')));
    }

    public function savePrice(MaterialCatalogueRequest $request, string $material, MaterialCatalogue $catalogue, ?string $card = null): RedirectResponse
    {
        $catalogue->savePrice($request->user('tenant'), $material, $request->validated(), $card, $request->isMethod('DELETE'));

        return redirect()->route('tenant.materials.price-cards', $material)->with('status', __('Price card saved.'));
    }

    public function books(MaterialCatalogueRequest $request, string $material, MaterialCatalogue $catalogue): RedirectResponse
    {
        $catalogue->assignBooks($request->user('tenant'), $material, $request->validated());

        return redirect()->route('tenant.materials.show', ['material' => $material, 'tab' => 'books'])->with('status', __('Material books saved.'));
    }
}
