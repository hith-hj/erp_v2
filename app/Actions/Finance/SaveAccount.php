<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Models\Operational\Account;
use App\Models\Operational\AccountType;
use App\Models\Operational\Material;
use App\Models\Primary\User;
use App\Services\Finance\FinanceRules;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class SaveAccount
{
    public function handle(User $actor, array $input, ?string $id = null): Account
    {
        app(OperationalAccess::class)->authorize($actor, 'accounts.'.($id === null ? 'create' : 'update'));
        $data = Validator::make($input, FinanceRules::account($id))->validate();
        try {
            return Account::transactional(function () use ($actor, $data, $id): Account {
                $material = Material::query()->lockForUpdate()->findOrFail($data['material_id']);
                AccountType::query()->lockForUpdate()->findOrFail($data['account_type_id']);
                if (! $material->is_active) {
                    throw ValidationException::withMessages(['material_id' => __('Select an active material.')]);
                }
                $record = $id === null ? new Account : Account::query()->lockForUpdate()->findOrFail($id);
                // Stable identity for future expense/manufacturing references.
                if ($id !== null && ($record->material_id !== $data['material_id'] || $record->account_type_id !== $data['account_type_id'])) {
                    throw ValidationException::withMessages(['account_type_id' => __('Account material and classification cannot be changed.')]);
                }
                $record->fill($data);
                if ($id === null) {
                    $record->created_by_user_id = $actor->id;
                    $record->save();
                } else {
                    $record->saveWithVersion((int) $data['version']);
                }

                return $record->refresh();
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['account_type_id' => __('This material already has an account of this type, including archived accounts.')]);
        }
    }
}
