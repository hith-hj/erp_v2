<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\ConfigureMaterialUnitsRequest;
use App\Services\ReferenceData\ReferenceDataService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class MaterialUnitController extends Controller
{
    public function __construct(private ReferenceDataService $service) {}

    public function show(Request $request, string $material): View
    {
        return view('tenant.reference-data.material-units', $this->service->materialUnits($request->user('tenant'), $material));
    }

    public function store(ConfigureMaterialUnitsRequest $request, string $material): RedirectResponse
    {
        $this->service->configureMaterialUnits($request->user('tenant'), $material, $request->validated());

        return redirect()->route('tenant.materials.units', $material)->with('status', __('Unit conversions saved.'));
    }
}
