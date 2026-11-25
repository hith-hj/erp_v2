<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Models\Operational\Currency;
use App\Models\Operational\Inventory;
use App\Models\Operational\Material;
use App\Models\Operational\OperationalModel;
use App\Models\Operational\Partner;
use App\Models\Operational\TradeDocument;
use App\Models\Operational\TradeLine;
use Illuminate\Validation\ValidationException;

final class TradeReferenceGuard
{
    public function archive(OperationalModel $record): void
    {
        $column = match (true) {
            $record instanceof Currency => 'currency_id', $record instanceof Partner => 'partner_id',
            $record instanceof Inventory => 'inventory_id', default => null,
        };
        $used = $column !== null && TradeDocument::withTrashed()->where($column, $record->id)->exists();
        if ($record instanceof Partner || $record instanceof Inventory) {
            $used = $used || \App\Models\Operational\CustomerRequest::withTrashed()->where($column, $record->id)->exists();
        }
        if ($record instanceof Partner) {
            $used = $used || \App\Models\Operational\PartnerCashEntry::withTrashed()->where('partner_id', $record->id)->exists();
        }
        if ($record instanceof Currency) {
            $used = $used || TradeDocument::withTrashed()->where('rate_base_id', $record->id)->exists();
            $used = $used || \App\Models\Operational\PartnerCashEntry::withTrashed()->where(fn ($q) => $q->where('currency_id', $record->id)->orWhere('base_currency_id', $record->id))->exists();
        }
        if ($record instanceof Material) {
            $used = TradeLine::withTrashed()->where('material_id', $record->id)->exists()
                || \App\Models\Operational\CustomerRequestLine::withTrashed()->where('material_id', $record->id)->exists();
        }
        if ($used) {
            throw ValidationException::withMessages(['record' => __('Records referenced by trade documents cannot be archived.')]);
        }
    }
}
