<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Models\Operational\Cashier;
use App\Models\Operational\Currency;
use App\Models\Primary\User;
use App\Services\Finance\FinanceRules;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class SaveCashier
{
    public function handle(User $actor, array $input, ?string $id = null): Cashier
    {
        app(OperationalAccess::class)->authorize($actor, 'cashiers.'.($id === null ? 'create' : 'update'));
        $data = Validator::make($input, FinanceRules::cashier($id))->validate();
        try {
            return Cashier::transactional(function () use ($actor, $data, $id): Cashier {
                Cashier::withTrashed()->orderBy('id')->lockForUpdate()->first();
                $record = $id === null ? new Cashier : Cashier::query()->lockForUpdate()->findOrFail($id);
                if ($id !== null && $record->currency_id !== $data['currency_id']) {
                    throw ValidationException::withMessages(['currency_id' => __('A cashier currency cannot be changed. Create another cashier.')]);
                }
                Currency::query()->lockForUpdate()->findOrFail($data['currency_id']);
                if ($record->is_default && ! $data['is_active']) {
                    throw ValidationException::withMessages(['is_active' => __('The default cashier must remain active.')]);
                }
                $record->fill($data);
                if ($id === null) {
                    $record->created_by_user_id = $actor->id;
                    if ($record->is_active && ! Cashier::query()->where('default_slot', 1)->exists()) {
                        $record->default_slot = 1;
                    }
                    $record->save();
                } else {
                    $record->saveWithVersion((int) $data['version']);
                }

                return $record->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => __('Cash changed. Reload and try again.')]);
        }
    }
}
