<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Models\Operational\Cashier;
use App\Models\Operational\CashPosting;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

final class ChangeCashier
{
    public function handle(User $actor, string $id, string $operation, int $version): void
    {
        abort_unless(in_array($operation, ['delete', 'set-default'], true), 404);
        app(OperationalAccess::class)->authorize($actor, 'cashiers.'.$operation);
        Cashier::transactional(function () use ($id, $operation, $version): void {
            $cashiers = Cashier::query()->orderBy('id')->lockForUpdate()->get();
            $record = $cashiers->firstWhere('id', $id) ?? abort(404);
            if ($operation === 'set-default') {
                if (! $record->is_active) {
                    throw ValidationException::withMessages(['record' => __('The default cashier must remain active.')]);
                }
                $record->saveWithVersion($version);
                foreach ($cashiers as $cashier) {
                    if ($cashier->is_default && $cashier->id !== $id) {
                        $cashier->default_slot = null;
                        $cashier->save();
                    }
                }
                $record->default_slot = 1;
                $record->save();
            } else {
                if ($record->is_default || ! BigDecimal::of($record->balance)->isZero()
                    || CashPosting::query()->where(fn ($query) => $query->where('cashier_id', $id)->orWhere('destination_id', $id))->exists()) {
                    throw ValidationException::withMessages(['record' => __('Default cashiers and cashiers with balances or history cannot be archived.')]);
                }
                $record->saveWithVersion($version);
                $record->delete();
            }
        });
    }
}
