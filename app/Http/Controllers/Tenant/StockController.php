<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StockIndexRequest;
use App\Http\Requests\Tenant\StockRequest;
use App\Services\Inventory\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class StockController extends Controller
{
    public function __construct(private StockService $service) {}

    public function index(StockIndexRequest $request): View
    {
        return view('tenant.stock.index', $this->service->index($request->user('tenant'), $request->validated()));
    }

    public function create(StockIndexRequest $request): View
    {
        return view('tenant.stock.create', $this->service->form($request->user('tenant'), $request->validated()));
    }

    public function store(StockRequest $request): RedirectResponse
    {
        $this->service->post($request->user('tenant'), $request->validated());

        return redirect()->route('tenant.stock.index')->with('status', __('Stock movement posted.'));
    }

    public function reverse(StockRequest $request, string $movement): RedirectResponse
    {
        $this->service->reverse($request->user('tenant'), $movement, $request->validated());

        return redirect()->route('tenant.stock.index')->with('status', __('Stock movement reversed.'));
    }
}
