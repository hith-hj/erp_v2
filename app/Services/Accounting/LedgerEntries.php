<?php

declare(strict_types=1);

namespace App\Services\Accounting;

use App\Actions\Accounting\PostAccountingEntry;
use App\Actions\Partners\PostPartnerCash;
use App\Models\Operational\AccountingEntry;
use App\Models\Operational\Capital;
use App\Models\Operational\Cashier;
use App\Models\Operational\Currency;
use App\Models\Operational\Expense;
use App\Models\Operational\Partner;
use App\Models\Operational\PartnerCashEntry;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class LedgerEntries
{
    public function choices(): array
    {
        $accounts = [];
        if (tenant_can('accounting.view')) {
            foreach (Expense::query()->orderBy('name')->get() as $expense) {
                $accounts[] = ['id' => 'expense:'.$expense->id, 'name' => __('Expense category').' · '.$expense->name];
            }
            if ($capital = Capital::query()->where('slot', 1)->first()) {
                $accounts[] = ['id' => 'capital:'.$capital->id, 'name' => __('Capital').' · '.$capital->name];
            }
        }
        if (tenant_can('partners.view')) {
            foreach (Partner::query()->where('is_active', true)->with('types')->orderBy('name')->get() as $partner) {
                foreach ($partner->types as $type) {
                    $role = mb_strtolower($type->code);
                    if (in_array($role, ['customer', 'vendor'], true)) {
                        $accounts[] = ['id' => $role.':'.$partner->id, 'name' => __(ucfirst($role)).' · '.$partner->name];
                    }
                }
            }
        }

        return ['accounts' => $accounts, 'cashiers' => Cashier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'currency_id']),
            'currencies' => Currency::query()->orderBy('code')->get(['id', 'code', 'rate_to_default'])];
    }

    public function post(User $actor, array $input): void
    {
        app(OperationalAccess::class)->authorize($actor, 'ledgers.view');
        $rows = is_array($input['rows'] ?? null) ? $input['rows'] : [];
        foreach ($rows as &$row) {
            if (is_array($row)) {
                $row['cashier_id'] = $input['cashier_id'] ?? $row['cashier_id'] ?? null;
                $row['reason'] = $row['reason'] ?? __('Ledger entry');
                $row['contributor_name'] = $row['contributor_name'] ?? $actor->name;
            }
        }
        unset($row);
        $input['rows'] = $rows;
        $data = Validator::make($input, [
            'request_key' => ['required', 'ulid'], 'rows' => ['required', 'array', 'min:1', 'max:50'],
            'rows.*' => ['required', 'array:account,cashier_id,currency_id,debit,credit,reason,contributor_name'],
            'rows.*.account' => ['required', 'regex:/^(expense|capital|customer|vendor):[0-9A-HJKMNP-TV-Z]{26}$/i'],
            'rows.*.cashier_id' => ['required', 'ulid'], 'rows.*.currency_id' => ['required', 'ulid'],
            'rows.*.debit' => ['nullable', ...array_slice(AccountingRules::amount(), 1)],
            'rows.*.credit' => ['nullable', ...array_slice(AccountingRules::amount(), 1)],
            'rows.*.reason' => ['required', 'string', 'max:500'],
            'rows.*.contributor_name' => ['nullable', 'string', 'max:255'],
        ])->validate();
        $hash = mb_substr(hash('sha256', json_encode([$actor->id, $data], JSON_THROW_ON_ERROR)), 0, 32);
        $prefix = 'ledger_'.$data['request_key'].'_';
        AccountingEntry::transactional(function () use ($actor, $data, $hash, $prefix): void {
            Currency::query()->orderBy('id')->lockForUpdate()->get();
            $keys = array_map(fn ($index) => $prefix.$hash.'_'.$index, array_keys($data['rows']));
            $existing = AccountingEntry::query()->where('request_key', 'like', $prefix.'%')->pluck('request_key')
                ->merge(PartnerCashEntry::query()->where('request_key', 'like', $prefix.'%')->pluck('request_key'))->all();
            if ($existing !== [] && (count($existing) !== count($keys) || array_diff($existing, $keys) !== [])) {
                throw ValidationException::withMessages(['request_key' => __('This request key was already used with different data.')]);
            }
            foreach ($data['rows'] as $index => $row) {
                try {
                    $incoming = filled($row['credit'] ?? null);
                    if ($incoming === filled($row['debit'] ?? null)) {
                        throw ValidationException::withMessages(['debit' => __('Enter either a debit or a credit.')]);
                    }
                    [$type, $id] = explode(':', $row['account']);
                    $payload = ['cashier_id' => $row['cashier_id'], 'currency_id' => $row['currency_id'],
                        'amount' => $incoming ? $row['credit'] : $row['debit'], 'reason' => $row['reason'], 'request_key' => $keys[$index]];
                    if (in_array($type, ['customer', 'vendor'], true)) {
                        app(PostPartnerCash::class)->handle($actor, $payload + ['kind' => $incoming ? 'receipt' : 'payment', 'partner_id' => $id, 'role' => $type]);
                    } else {
                        app(OperationalAccess::class)->authorize($actor, 'accounting.view');
                        if ($type === 'capital') {
                            Capital::query()->where('slot', 1)->findOrFail($id);
                        }
                        app(PostAccountingEntry::class)->handle($actor, $payload + ($type === 'expense'
                            ? ['kind' => $incoming ? 'expense-receipt' : 'expense-payment', 'expense_id' => $id]
                            : ['kind' => $incoming ? 'capital-contribution' : 'capital-withdrawal', 'contributor_name' => $row['contributor_name'] ?? '']));
                    }
                } catch (ValidationException $exception) {
                    $errors = [];
                    foreach ($exception->errors() as $field => $messages) {
                        $errors['rows.'.$index.'.'.$field] = $messages;
                    }
                    throw ValidationException::withMessages($errors);
                }
            }
        });
    }
}
