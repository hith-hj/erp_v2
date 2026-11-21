<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Models\Operational\Currency;
use App\Models\Operational\Material;
use App\Models\Operational\MaterialUnit;
use App\Services\Finance\CustomerCatalogue;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class CustomerPricesController
{
    public function show(Request $request, string $material): View
    {
        app(OperationalAccess::class)->authorize($request->user('tenant'), 'customer-catalogue.view');
        $material = Material::query()->findOrFail($material);
        $mappings = $material->unitMappings()->whereHas('unit')->with(['unit'])->orderByDesc('default_slot')->orderBy('id')->get();
        $currency = Currency::query()->where('default_slot', 1)->first();

        return view('tenant.materials.customer-prices', compact('material', 'mappings', 'currency'));
    }

    public function update(Request $request, string $material, string $mapping): RedirectResponse
    {
        app(OperationalAccess::class)->authorize($request->user('tenant'), 'customer-catalogue.update');
        $data = $request->validate([
            'currency_id' => ['required', 'ulid'],
            'version' => ['required', 'integer', 'min:1'],
            'price' => ['present', 'nullable', 'string', 'regex:'.CustomerCatalogue::PRICE_PATTERN],
        ]);

        MaterialUnit::transactional(function () use ($material, $mapping, $data): void {
            $currency = Currency::query()->where('default_slot', 1)->lockForUpdate()->first();
            if ($currency?->id !== $data['currency_id']) {
                throw ValidationException::withMessages(['currency_id' => __('The default currency changed. Review the price and try again.')]);
            }
            $record = MaterialUnit::query()->where('material_id', $material)->whereHas('material')->whereHas('unit')
                ->lockForUpdate()->findOrFail($mapping);
            $record->customer_unit_price = $data['price'];
            $record->customer_price_currency_id = $data['price'] === null ? null : $currency->id;
            $record->saveWithVersion((int) $data['version']);
        });

        return redirect()->route('tenant.materials.customer-prices', $material)->with('status', __('Customer price saved.'));
    }
}
