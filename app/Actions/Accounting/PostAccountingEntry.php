<?php

declare(strict_types=1);

namespace App\Actions\Accounting;

use App\Actions\Finance\PostCash;
use App\Models\Operational\AccountingEntry;
use App\Models\Operational\Capital;
use App\Models\Operational\Cashier;
use App\Models\Operational\CashPosting;
use App\Models\Operational\Currency;
use App\Models\Operational\Expense;
use App\Models\Operational\Material;
use App\Models\Primary\User;
use App\Services\Accounting\AccountingRules;
use App\Services\Finance\TradeRetry;
use App\Services\Tenancy\OperationalAccess;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class PostAccountingEntry
{
    public function handle(User $actor, array $input, ?string $reverseId = null, ?array $capitalBatch = null): AccountingEntry
    {
        $kind = $input['kind'] ?? null;
        $ability = $reverseId === null ? (is_string($kind) ? (AccountingRules::KINDS[$kind] ?? null) : null) : 'reverse';
        abort_if($ability === null, 403);
        app(OperationalAccess::class)->authorize($actor, 'accounting.'.$ability);
        $data = Validator::make($input, $reverseId === null ? AccountingRules::entry() : AccountingRules::reversal())->validate();
        $fingerprint = hash('sha256', json_encode([$actor->id, $reverseId, $data], JSON_THROW_ON_ERROR));

        return app(TradeRetry::class)->run(AccountingEntry::class, $data['request_key'], $fingerprint, fn () => AccountingEntry::transactional(function () use ($actor, $data, $reverseId, $fingerprint, $capitalBatch): AccountingEntry {
            if ($reverseId !== null) {
                $original = AccountingEntry::query()->lockForUpdate()->findOrFail($reverseId);
                if ($original->cash_posting_id !== null) {
                    app(OperationalAccess::class)->authorize($actor, 'cash-postings.reverse');
                }
                if ($existing = $this->retry($data['request_key'], $fingerprint)) {
                    return $existing;
                }
                if ($original->kind === 'reversal' || $original->reversal()->exists()) {
                    throw ValidationException::withMessages(['record' => __('This accounting entry cannot be reversed again.')]);
                }
                $cash = $original->cash_posting_id === null ? null : $this->reverseCash($actor, $original, $data, $fingerprint);

                return AccountingEntry::create([
                    ...$original->only(['expense_id', 'material_id', 'capital_id', 'contributor_name', 'currency_id', 'currency_code', 'rate_base_id', 'currency_rate', 'amount']),
                    'kind' => 'reversal', 'cash_posting_id' => $cash?->id, 'reverses_id' => $original->id,
                    'reason' => $data['reason'], 'request_key' => $data['request_key'], 'fingerprint' => $fingerprint, 'created_by_user_id' => $actor->id,
                ]);
            }

            $allocation = $data['kind'] === 'allocation';
            $capitalKind = str_starts_with($data['kind'], 'capital-');
            if ($allocation) {
                app(OperationalAccess::class)->authorize($actor, 'materials.view');
                $material = Material::query()->where('is_active', true)->lockForUpdate()->findOrFail($data['material_id']);
            }
            // Same currency lock order as trade settlement / currency maintenance.
            $currencies = Currency::query()->orderBy('id')->lockForUpdate()->get();
            $currency = $currencies->firstWhere('id', $data['currency_id']);
            $base = $currencies->firstWhere('default_slot', 1);
            if ($currency === null || $base === null || BigDecimal::of($currency->rate_to_default)->isLessThanOrEqualTo(0)) {
                throw ValidationException::withMessages(['currency_id' => __('Configure the accounting currencies first.')]);
            }
            $expense = $capitalKind ? null : Expense::query()->lockForUpdate()->findOrFail($data['expense_id']);
            $capital = $capitalKind ? Capital::query()->where('slot', 1)->lockForUpdate()->firstOrFail() : null;
            if (! $allocation) {
                $cashier = Cashier::query()->where('is_active', true)->findOrFail($data['cashier_id']);
                if ($cashier->currency_id !== $currency->id) {
                    throw ValidationException::withMessages(['currency_id' => __('Use the cashier currency for accounting cash entries.')]);
                }
                app(OperationalAccess::class)->authorize($actor, 'cash-postings.'.$this->cashKind($data['kind']));
            }
            if ($existing = $this->retry($data['request_key'], $fingerprint)) {
                return $existing;
            }
            $cash = $allocation ? null : app(PostCash::class)->handle($actor, [
                'kind' => $this->cashKind($data['kind']), 'cashier_id' => $data['cashier_id'], 'amount' => $data['amount'],
                'reason' => $data['reason'], 'request_key' => 'accounting_'.$data['request_key'],
            ]);

            return AccountingEntry::create([
                'kind' => $data['kind'], 'expense_id' => $expense?->id, 'material_id' => $allocation ? $material->id : null,
                'capital_batch_key' => $capitalBatch['key'] ?? null, 'capital_batch_fingerprint' => $capitalBatch['fingerprint'] ?? null, 'capital_id' => $capital?->id, 'contributor_name' => $data['contributor_name'] ?? null, 'currency_id' => $currency->id, 'currency_code' => $currency->code,
                'rate_base_id' => $base->id, 'currency_rate' => $currency->rate_to_default,
                'amount' => (string) BigDecimal::of($data['amount'])->toScale(8), 'cash_posting_id' => $cash?->id,
                'reason' => $data['reason'], 'request_key' => $data['request_key'], 'fingerprint' => $fingerprint, 'created_by_user_id' => $actor->id,
            ]);
        }));
    }

    private function retry(string $key, string $fingerprint): ?AccountingEntry
    {
        $existing = AccountingEntry::query()->where('request_key', $key)->first();
        if ($existing !== null && ! hash_equals($existing->fingerprint, $fingerprint)) {
            throw ValidationException::withMessages(['request_key' => __('This request key was already used with different data.')]);
        }

        return $existing;
    }

    private function cashKind(string $kind): string
    {
        return in_array($kind, ['expense-receipt', 'capital-contribution'], true) ? 'deposit' : 'withdrawal';
    }

    private function reverseCash(User $actor, AccountingEntry $entry, array $data, string $fingerprint): CashPosting
    {
        $original = CashPosting::query()->findOrFail($entry->cash_posting_id);
        $cashier = Cashier::query()->where('is_active', true)->lockForUpdate()->findOrFail($original->cashier_id);
        if (CashPosting::query()->where('reverses_id', $original->id)->exists()) {
            throw ValidationException::withMessages(['record' => __('This cash posting cannot be reversed again.')]);
        }
        $amount = BigDecimal::of($original->amount);
        $balance = BigDecimal::of($cashier->balance)->plus($original->kind === 'deposit' ? $amount->negated() : $amount);
        if ($balance->isNegative() || $balance->isGreaterThanOrEqualTo('1000000000000000000000000')) {
            throw ValidationException::withMessages(['amount' => __('The reversal exceeds available cash or supported balance precision.')]);
        }
        $cashier->balance = (string) $balance->strippedOfTrailingZeros();
        $cashier->save();

        return CashPosting::create([
            'cashier_id' => $cashier->id, 'currency_id' => $original->currency_id, 'currency_code' => $original->currency_code,
            'kind' => 'reversal', 'amount' => $original->amount, 'reverses_id' => $original->id,
            'reason' => $data['reason'], 'request_key' => 'accounting_'.$data['request_key'], 'fingerprint' => $fingerprint, 'created_by_user_id' => $actor->id,
        ]);
    }
}
