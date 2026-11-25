<?php

declare(strict_types=1);

namespace App\Actions\ReferenceData;

use App\Enums\ReferenceResource;
use App\Models\Operational\Currency;
use App\Models\Operational\PartnerType;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Validation\ValidationException;

final class ArchiveReferenceRecord
{
    public function handle(User $actor, ReferenceResource $resource, string $id, int $version): void
    {
        app(OperationalAccess::class)->authorize($actor, $resource->value.'.delete');
        $class = $resource->model();
        $class::transactional(function () use ($class, $id, $version): void {
            $record = $class::query()->lockForUpdate()->findOrFail($id);
            app(\App\Services\Accounting\AccountingReferenceGuard::class)->archive($record);
            app(\App\Services\Finance\TradeReferenceGuard::class)->archive($record);
            app(\App\Services\Manufacturing\ManufacturingReferenceGuard::class)->archive($record);
            if (($record instanceof Currency || $record instanceof \App\Models\Operational\Unit)
                && \App\Models\Operational\MaterialPriceCard::query()->where($record instanceof Currency ? 'currency_id' : 'unit_id', $id)->exists()) {
                throw ValidationException::withMessages(['record' => __('Archive related price cards before archiving this currency or unit.')]);
            }
            if ($record instanceof \App\Models\Operational\Unit && $record->materialUnits()->withTrashed()->exists()) {
                throw ValidationException::withMessages(['record' => __('A unit used by material conversions cannot be archived.')]);
            }
            if ($record instanceof Currency && \App\Models\Operational\Cashier::withTrashed()->where('currency_id', $id)->exists()) {
                throw ValidationException::withMessages(['record' => __('A currency used by cashiers cannot be archived.')]);
            }
            if ($record instanceof Currency && $record->is_default) {
                throw ValidationException::withMessages(['record' => __('The default currency cannot be archived.')]);
            }
            if ($record instanceof PartnerType && $record->partners()->withTrashed()->exists()) {
                throw ValidationException::withMessages(['record' => __('A partner type in use cannot be archived.')]);
            }
            $record->saveWithVersion($version);
            $record->delete();
        });
    }
}
