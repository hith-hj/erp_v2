<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Models\Operational\Cashier;
use App\Models\Operational\CashPosting;
use App\Models\Primary\User;
use App\Services\Finance\FinanceRules;
use App\Services\Tenancy\OperationalAccess;
use Brick\Math\BigDecimal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class PostCash
{
    public function handle(User $actor, array $input, ?string $reverseId = null): CashPosting
    {
        $ability = $reverseId === null ? ($input['kind'] ?? '') : 'reverse';
        abort_unless(is_string($ability) && in_array($ability, ['deposit', 'withdrawal', 'transfer', 'reverse'], true), 403);
        app(OperationalAccess::class)->authorize($actor, 'cash-postings.'.$ability);
        $data = Validator::make($input, $reverseId === null ? FinanceRules::posting() : FinanceRules::reversal())->validate();
        $fingerprint = hash('sha256', json_encode([$actor->id, $reverseId, $data], JSON_THROW_ON_ERROR));
        try {
            return CashPosting::transactional(function () use ($actor, $data, $reverseId, $fingerprint): CashPosting {
                $original = $reverseId === null ? null : CashPosting::query()->findOrFail($reverseId);
                if ($original !== null && \App\Models\Operational\PartnerCashEntry::query()->where('cash_posting_id', $original->id)->exists()) {
                    throw ValidationException::withMessages(['record' => __('Partner cash entries must be reversed through the partner workflow.')]);
                }
                if ($original !== null && \App\Models\Operational\TradeSettlement::query()->where('cash_posting_id', $original->id)->exists()) {
                    throw ValidationException::withMessages(['record' => __('Document settlements must be corrected through the document workflow.')]);
                }
                if ($original !== null && \App\Models\Operational\AccountingEntry::query()->where('cash_posting_id', $original->id)->exists()) {
                    throw ValidationException::withMessages(['record' => __('Accounting cash entries must be reversed through accounting.')]);
                }
                $sourceId = $original?->cashier_id ?? $data['cashier_id'];
                $destinationId = $original?->destination_id ?? ($data['destination_id'] ?? null);
                $ids = array_values(array_filter([$sourceId, $destinationId]));
                // Consistent lock order also serializes balance checks and reversals.
                $cashiers = Cashier::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
                if ($existing = CashPosting::query()->where('request_key', $data['request_key'])->lockForUpdate()->first()) {
                    return $this->retry($existing, $fingerprint);
                }
                if ($cashiers->count() !== count($ids) || $cashiers->contains(fn ($cashier) => ! $cashier->is_active)) {
                    throw ValidationException::withMessages(['cashier_id' => __('Select active cashiers in this database.')]);
                }
                $source = $cashiers->firstWhere('id', $sourceId);
                $destination = $destinationId === null ? null : $cashiers->firstWhere('id', $destinationId);
                if ($destination !== null && $destination->currency_id !== $source->currency_id) {
                    throw ValidationException::withMessages(['destination_id' => __('Cash transfers require matching currencies.')]);
                }
                if ($original !== null && ($original->kind === 'reversal' || CashPosting::query()->where('reverses_id', $original->id)->exists())) {
                    throw ValidationException::withMessages(['record' => __('This cash posting cannot be reversed again.')]);
                }
                $amount = BigDecimal::of($original?->amount ?? $data['amount'])->strippedOfTrailingZeros();
                $kind = $original?->kind ?? $data['kind'];
                $delta = $kind === 'deposit' ? $amount : $amount->negated();
                if ($original !== null) {
                    $delta = $delta->negated();
                }
                $this->adjust($source, $delta);
                if ($kind === 'transfer') {
                    $this->adjust($destination, $delta->negated());
                }

                return CashPosting::create([
                    'cashier_id' => $sourceId, 'destination_id' => $destinationId,
                    'currency_id' => $source->currency_id, 'currency_code' => $original?->currency_code ?? $source->currency->code,
                    'kind' => $original === null ? $kind : 'reversal', 'amount' => (string) $amount,
                    'reason' => $data['reason'], 'request_key' => $data['request_key'], 'fingerprint' => $fingerprint,
                    'reverses_id' => $original?->id, 'created_by_user_id' => $actor->id,
                ]);
            });
        } catch (UniqueConstraintViolationException) {
            if ($existing = CashPosting::query()->where('request_key', $data['request_key'])->first()) {
                return $this->retry($existing, $fingerprint);
            }
            throw ValidationException::withMessages(['record' => __('Cash changed. Reload and try again.')]);
        }
    }

    private function retry(CashPosting $posting, string $fingerprint): CashPosting
    {
        if (! hash_equals($posting->fingerprint, $fingerprint)) {
            throw ValidationException::withMessages(['request_key' => __('This request key was already used with different cash data.')]);
        }

        return $posting;
    }

    private function adjust(Cashier $cashier, BigDecimal $delta): void
    {
        $balance = BigDecimal::of($cashier->balance)->plus($delta)->strippedOfTrailingZeros();
        if ($balance->isNegative()) {
            throw ValidationException::withMessages(['amount' => __('Insufficient cashier funds.')]);
        }
        if ($balance->isGreaterThanOrEqualTo('1000000000000000000000000') || $balance->getScale() > 8) {
            throw ValidationException::withMessages(['amount' => __('The cash balance exceeds supported precision.')]);
        }
        $cashier->balance = (string) $balance;
        $cashier->save();
    }
}
