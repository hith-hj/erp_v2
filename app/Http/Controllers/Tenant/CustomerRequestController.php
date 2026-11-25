<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Finance\ReviewCustomerRequest;
use App\Actions\Finance\SubmitCustomerRequest;
use App\Models\Operational\Currency;
use App\Models\Operational\Inventory;
use App\Models\Operational\Material;
use App\Models\Operational\MaterialUnit;
use App\Models\Operational\Partner;
use App\Models\Operational\Unit;
use App\Services\Finance\CustomerRequests;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class CustomerRequestController
{
    public function index(Request $http, CustomerRequests $service): mixed
    {
        $web = $http->route('app') === null;
        $statuses = ['submitted', 'accepted', 'rejected'];
        $rules = ['status' => ['nullable', Rule::in($web ? [...$statuses, 'all'] : $statuses)], 'page' => ['nullable', 'integer', 'min:1']];
        if ($web) {
            $rules['search'] = ['nullable', 'string', 'max:255'];
        }
        $filters = $http->validate($rules);
        $query = $service->visible($http->user('tenant'), $http->route('app') === 'customers');
        $selectedStatus = $filters['status'] ?? ($web ? 'submitted' : 'all');
        $search = $filters['search'] ?? null;
        $pendingCount = $web ? (clone $query)->where('status', 'submitted')->count() : null;
        if (filled($search)) {
            $pattern = '%'.$search.'%';
            $query->where(function (Builder $query) use ($pattern): void {
                $query->where('reference', 'like', $pattern)->orWhere('id', 'like', $pattern)
                    ->orWhereIn('partner_id', Partner::withTrashed()->where('name', 'like', $pattern)->select('id'));
            });
        }
        $records = $query->when($selectedStatus !== 'all', fn ($query) => $query->where('status', $selectedStatus))
            ->orderByDesc('id')->paginate(25)->withQueryString();
        if (! $web) {
            return response()->json($records->through(fn ($record) => $service->detail($record)))->header('Cache-Control', 'private, no-store');
        }
        $partners = Partner::withTrashed()->whereIn('id', $records->pluck('partner_id'))->pluck('name', 'id');

        return view('tenant.customer-requests.index', compact('records', 'partners', 'selectedStatus', 'pendingCount', 'search'));
    }

    public function show(Request $http, string $order, CustomerRequests $service): mixed
    {
        $record = $service->visible($http->user('tenant'), $http->route('app') === 'customers')->findOrFail($order);
        if ($http->route('app') !== null) {
            return response()->json(['data' => $service->detail($record)])->header('Cache-Control', 'private, no-store');
        }
        $lines = $record->lines()->orderBy('id')->get();
        $materials = Material::withTrashed()->whereIn('id', $lines->pluck('material_id'))->pluck('name', 'id');
        $units = Unit::withTrashed()->pluck('code', 'id');
        $defaultUnits = MaterialUnit::query()->whereIn('material_id', $lines->pluck('material_id'))->where('default_slot', 1)->pluck('unit_id', 'material_id');
        $currencies = Currency::query()->orderBy('name')->pluck('code', 'id');
        $partner = Partner::withTrashed()->findOrFail($record->partner_id);
        $inventory = Inventory::withTrashed()->findOrFail($record->inventory_id);
        $availability = $service->availability($record);
        $stockWarnings = $record->status === 'submitted' ? $service->stockWarnings($lines, $availability) : [];

        return view('tenant.customer-requests.show', compact('record', 'lines', 'materials', 'units', 'defaultUnits', 'currencies', 'partner', 'inventory', 'availability', 'stockWarnings'));
    }

    public function availability(Request $http, string $order, CustomerRequests $service): mixed
    {
        $record = $service->visible($http->user('tenant'), false)->findOrFail($order);

        $availability = $service->availability($record);

        return response()->json([
            'availability' => $availability,
            'stockWarnings' => $record->status === 'submitted' ? $service->stockWarnings($record->lines()->get(), $availability) : [],
            'status' => $record->status,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $http, SubmitCustomerRequest $submit, CustomerRequests $service): mixed
    {
        $record = $submit->handle($http->user('tenant'), $http->only('reference', 'note', 'request_key', 'lines'));

        return response()->json(['data' => $service->detail($record)], 201)->header('Cache-Control', 'private, no-store');
    }

    public function review(Request $http, string $order, ReviewCustomerRequest $review, CustomerRequests $service): mixed
    {
        $record = $review->handle($http->user('tenant'), $order, $http->only('decision', 'currency_id', 'reason', 'lines'));
        if ($http->route('app') !== null) {
            return response()->json(['data' => $service->detail($record)])->header('Cache-Control', 'private, no-store');
        }

        return redirect()->route('tenant.customer-orders.show', $record->id)
            ->with('status', $record->status === 'accepted' ? __('Customer request accepted and invoice posted.') : __('Customer request rejected.'));
    }
}
