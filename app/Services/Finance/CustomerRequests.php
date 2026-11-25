<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Models\Operational\CustomerRequest;
use App\Models\Operational\CustomerRequestLine;
use App\Models\Operational\MaterialUnit;
use App\Models\Operational\StockBalance;
use App\Models\Primary\User;
use App\Services\Tenancy\CustomerAppAccess;
use App\Services\Tenancy\OperationalAccess;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class CustomerRequests
{
    public function visible(User $actor, bool $customer): Builder
    {
        app(OperationalAccess::class)->authorize($actor, $customer ? 'customer-app.view' : 'customer-orders.review');
        $query = CustomerRequest::query();
        if ($customer) {
            $partnerId = app(CustomerAppAccess::class)->partnerId($actor, operationalDatabase()->id) ?? abort(403);
            $query->where('partner_id', $partnerId)->where('created_by_user_id', $actor->id);
        }

        return $query;
    }

    public function detail(CustomerRequest $request): array
    {
        return $request->only(['id', 'status', 'reference', 'note', 'partner_id', 'inventory_id', 'trade_document_id',
            'rejection_reason', 'reviewed_at', 'created_by_user_id', 'created_at', 'updated_at']) + [
                'lines' => $request->lines()->orderBy('id')->get(['id', 'material_id', 'unit_id', 'quantity']),
            ];
    }

    public function availability(CustomerRequest $request): array
    {
        return StockBalance::query()->where('inventory_id', $request->inventory_id)
            ->whereIn('material_id', $request->lines()->select('material_id'))->pluck('quantity', 'material_id')->all();
    }

    /**
     * @param  Collection<int, CustomerRequestLine>  $lines
     * @return array<string, string>
     */
    public function stockWarnings(Collection $lines, array $availability): array
    {
        $mappings = MaterialUnit::query()->whereIn('material_id', $lines->pluck('material_id'))
            ->get(['material_id', 'unit_id', 'rate_to_default'])->groupBy('material_id');
        $warnings = [];

        foreach ($lines->groupBy('material_id') as $materialId => $materialLines) {
            $rates = $mappings->get($materialId, collect())->pluck('rate_to_default', 'unit_id');
            $requested = BigDecimal::zero();
            foreach ($materialLines as $line) {
                $rate = $rates[$line->unit_id] ?? null;
                if ($rate === null) {
                    $warnings[$materialId] = 'missing-unit';

                    continue 2;
                }
                $requested = $requested->plus(BigDecimal::of($line->quantity)->multipliedBy($rate));
            }
            if ($requested->isGreaterThan($availability[$materialId] ?? '0')) {
                $warnings[$materialId] = 'insufficient';
            }
        }

        return $warnings;
    }
}
