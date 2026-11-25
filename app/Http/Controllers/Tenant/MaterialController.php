<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\ArchiveMaterialRequest;
use App\Http\Requests\Tenant\MaterialFormRequest;
use App\Http\Requests\Tenant\MaterialIndexRequest;
use App\Http\Requests\Tenant\StoreMaterialRequest;
use App\Http\Requests\Tenant\UpdateMaterialRequest;
use App\Services\Materials\MaterialInventory;
use App\Services\Materials\MaterialService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class MaterialController extends Controller
{
    public function __construct(private MaterialService $service) {}

    public function allocateExpense(\App\Http\Requests\Tenant\MaterialExpenseRequest $request, string $material): RedirectResponse
    {
        app(\App\Services\Accounting\MaterialCosts::class)->allocate($request->user('tenant'), $material, $request->validated());

        return redirect()->route('tenant.materials.show', ['material' => $material, 'tab' => 'costs'])
            ->with('status', __('Accounting operation completed.'));
    }

    public function index(MaterialIndexRequest $request): View
    {
        return view('tenant.materials.index', $this->service->index($request->user('tenant'), $request->validated()));
    }

    public function create(MaterialFormRequest $request): View
    {
        return view('tenant.materials.create', $this->service->form($request->user('tenant'), null, $request->validated()));
    }

    public function show(MaterialFormRequest $request, string $material, MaterialInventory $inventory): View
    {
        $actor = $request->user('tenant');
        $data = $this->service->form($actor, $material, $request->validated());
        $tab = $request->query('tab');

        if ($tab === 'distribution' && tenant_can('inventories.view')) {
            $data += $inventory->distribution($actor, $data['material']);
        } elseif ($tab === 'movements' && tenant_can('stock.view')) {
            $data += $inventory->movements($actor, $data['material']);
        }

        return view('tenant.materials.show', $data);
    }

    public function store(StoreMaterialRequest $request): RedirectResponse
    {
        $material = $this->service->save($request->user('tenant'), $request->materialAttributes());
        $location = $request->input('view') === 'tree' ? ['view' => 'tree', 'branch' => $material->parent_id] : [];

        return redirect()->route('tenant.materials.index', $location)->with('status', __('Material created.'));
    }

    public function moveForm(MaterialFormRequest $request, string $material): View
    {
        return view('tenant.materials.move', $this->service->moveForm($request->user('tenant'), $material, $request->validated()));
    }

    public function move(Request $request, string $material): RedirectResponse
    {
        $moved = $this->service->move($request->user('tenant'), $material, $request->only('parent_id', 'version'));

        return redirect()->route('tenant.materials.index', ['view' => 'tree', 'branch' => $moved->parent_id])
            ->with('status', __('Material moved.'));
    }

    public function update(UpdateMaterialRequest $request, string $material): RedirectResponse
    {
        $this->service->save($request->user('tenant'), $request->materialAttributes(), $material);

        return redirect()->route('tenant.materials.show', $material)->with('status', __('Material updated.'));
    }

    public function destroy(ArchiveMaterialRequest $request, string $material): RedirectResponse
    {
        $this->service->archive($request->user('tenant'), $material, (int) $request->validated('version'));

        return redirect()->route('tenant.materials.index')->with('status', __('Material deleted.'));
    }
}
