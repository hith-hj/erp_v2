<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\InventoryIndexRequest;
use App\Http\Requests\Tenant\InventoryOperationRequest;
use App\Http\Requests\Tenant\InventoryRequest;
use App\Services\Inventory\InventoryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class InventoryController extends Controller
{
    public function __construct(private InventoryService $service) {}

    public function census(Request $request): View
    {
        return view('tenant.inventories.census', app(\App\Services\Inventory\StockCensus::class)->index($request->user('tenant'), $request->query()));
    }

    public function index(InventoryIndexRequest $request): View
    {
        return view('tenant.inventories.index', $this->service->index($request->user('tenant'), $request->validated()));
    }

    public function show(InventoryIndexRequest $request, string $inventory): View
    {
        return view('tenant.inventories.show', $this->service->show($request->user('tenant'), $inventory, $request->validated()));
    }

    public function create(Request $request): View
    {
        return view('tenant.inventories.form', $this->service->form($request->user('tenant')));
    }

    public function edit(Request $request, string $inventory): View
    {
        return view('tenant.inventories.form', $this->service->form($request->user('tenant'), $inventory));
    }

    public function store(InventoryRequest $request): RedirectResponse
    {
        $record = $this->service->save($request->user('tenant'), $request->validated());

        return redirect()->route('tenant.inventories.show', $record->id)->with('status', __('Inventory saved.'));
    }

    public function update(InventoryRequest $request, string $inventory): RedirectResponse
    {
        $this->service->save($request->user('tenant'), $request->validated(), $inventory);

        return redirect()->route('tenant.inventories.show', $inventory)->with('status', __('Inventory saved.'));
    }

    public function change(InventoryOperationRequest $request, string $inventory): RedirectResponse
    {
        $this->service->change($request->user('tenant'), $inventory, $request->route('inventoryOperation'), (int) $request->validated('version'));

        return redirect()->route('tenant.inventories.index')->with('status', __('Inventory saved.'));
    }

    public function assign(InventoryOperationRequest $request, string $inventory): RedirectResponse
    {
        $this->service->assign($request->user('tenant'), $inventory, $request->route('material') ?? $request->validated('material_id'), $request->isMethod('DELETE'));

        return redirect()->route('tenant.inventories.show', $inventory)->with('status', __('Inventory assignment saved.'));
    }
}
