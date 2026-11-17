<?php

declare(strict_types=1);

namespace App\Actions\Partners;

use App\Actions\Finance\PostCash;
use App\Models\Operational\Cashier;
use App\Models\Operational\CashPosting;
use App\Models\Operational\Currency;
use App\Models\Operational\Partner;
use App\Models\Operational\PartnerCashEntry;
use App\Models\Primary\User;
use App\Services\Accounting\AccountingRules;
use App\Services\Finance\DocumentAmounts;
use App\Services\Finance\TradeRetry;
use App\Services\Partners\PartnerFinanceRules;
use App\Services\Tenancy\OperationalAccess;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class PostPartnerCash
{
    public function handle(User $actor, array $input, ?string $reverseId = null): PartnerCashEntry
    {
        $ability = $reverseId !== null ? 'reverse' : match ($input['kind'] ?? null) {
            'receipt' => 'receive', 'payment' => 'pay', default => null
        };
        abort_if($ability === null, 403);
        app(OperationalAccess::class)->authorize($actor, 'partner-finance.'.$ability);
        app(OperationalAccess::class)->authorize($actor, 'partners.view');
        app(OperationalAccess::class)->authorize($actor, 'cash-postings.'.($reverseId !== null ? 'reverse' : ($ability === 'receive' ? 'deposit' : 'withdrawal')));
        $data = Validator::make($input, $reverseId !== null ? AccountingRules::reversal() : PartnerFinanceRules::entry())->validate();
        $fingerprint = hash('sha256', json_encode([$actor->id, $reverseId, $data], JSON_THROW_ON_ERROR));

        return app(TradeRetry::class)->run(PartnerCashEntry::class, $data['request_key'], $fingerprint, fn () => PartnerCashEntry::transactional(function () use ($actor, $data, $reverseId, $fingerprint): PartnerCashEntry {
            // Serialize activity against partner archival/classification changes before locking cash.
            $original = $reverseId === null ? null : PartnerCashEntry::query()->findOrFail($reverseId);
            $partner = Partner::query()->lockForUpdate()->findOrFail($original?->partner_id ?? $data['partner_id']);
            if ($existing = PartnerCashEntry::query()->where('request_key', $data['request_key'])->first()) {
                if (! hash_equals($existing->fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['request_key' => __('This request key was already used with different data.')]);
                }

                return $existing;
            }
            if ($original !== null) {
                if ($original->kind === 'reversal' || $original->reversal()->exists()) {
                    throw ValidationException::withMessages(['record' => __('This partner entry cannot be reversed again.')]);
                }
                $posting = $original->cashPosting;
                $cashier = Cashier::query()->where('is_active', true)->lockForUpdate()->findOrFail($posting->cashier_id);
                if (CashPosting::query()->where('reverses_id', $posting->id)->exists()) {
                    throw ValidationException::withMessages(['record' => __('This cash posting cannot be reversed again.')]);
                }
                $amount = BigDecimal::of($posting->amount);
                $balance = BigDecimal::of($cashier->balance)->plus($original->kind === 'receipt' ? $amount->negated() : $amount);
                if ($balance->isNegative() || $balance->isGreaterThanOrEqualTo('1000000000000000000000000')) {
                    throw ValidationException::withMessages(['amount' => __('The reversal exceeds available cash or supported balance precision.')]);
                }
                $cashier->balance = (string) $balance->strippedOfTrailingZeros();
                $cashier->save();
                $cash = CashPosting::create(['cashier_id' => $cashier->id, 'currency_id' => $posting->currency_id,
                    'currency_code' => $posting->currency_code, 'kind' => 'reversal', 'amount' => $posting->amount,
                    'reverses_id' => $posting->id, 'reason' => $data['reason'], 'request_key' => 'partner_'.Str::ulid(),
                    'fingerprint' => $fingerprint, 'created_by_user_id' => $actor->id]);

                return PartnerCashEntry::create([...$original->only(['partner_id', 'role', 'currency_id', 'currency_code', 'amount',
                    'base_currency_id', 'currency_rate', 'cashier_rate', 'accepted_rate', 'overridden']),
                    'kind' => 'reversal', 'reverses_id' => $original->id, 'cash_posting_id' => $cash->id,
                    'reason' => $data['reason'], 'request_key' => $data['request_key'], 'fingerprint' => $fingerprint, 'created_by_user_id' => $actor->id]);
            }
            if (! $partner->is_active || ! $partner->types()->whereRaw('LOWER(code) = ?', [$data['role']])->exists()) {
                throw ValidationException::withMessages(['partner_id' => __('Select an active partner with the selected role.')]);
            }
            $currencies = Currency::query()->orderBy('id')->lockForUpdate()->get();
            $base = $currencies->firstWhere('default_slot', 1);
            $currency = $currencies->firstWhere('id', $data['currency_id']);
            $cashier = Cashier::query()->where('is_active', true)->findOrFail($data['cashier_id']);
            $cashCurrency = $currencies->firstWhere('id', $cashier->currency_id);
            if ($base === null || $currency === null || $cashCurrency === null) {
                throw ValidationException::withMessages(['currency_id' => __('Configure the settlement currencies first.')]);
            }
            $amounts = app(DocumentAmounts::class);
            try {
                $suggestion = $currency->id === $cashCurrency->id ? '1' : $amounts->suggestedRate($cashCurrency->rate_to_default, $currency->rate_to_default);
                $calculation = $amounts->settlement($data['amount'], $suggestion, $data['rate'] ?? null, $currency->id === $cashCurrency->id);
            } catch (InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['rate' => __($exception->getMessage())]);
            }
            // The aggregate owns retries. A server-generated child key prevents a generic cash retry from being adopted as a new partner posting.
            $cash = app(PostCash::class)->handle($actor, ['kind' => $data['kind'] === 'receipt' ? 'deposit' : 'withdrawal',
                'cashier_id' => $cashier->id, 'amount' => $data['amount'], 'reason' => $data['reason'], 'request_key' => 'partner_'.Str::ulid()]);

            return PartnerCashEntry::create(['partner_id' => $partner->id, 'role' => $data['role'], 'kind' => $data['kind'],
                'currency_id' => $currency->id, 'currency_code' => $currency->code, 'amount' => $calculation['credited'],
                'base_currency_id' => $base->id, 'currency_rate' => $currency->rate_to_default, 'cashier_rate' => $cashCurrency->rate_to_default,
                'accepted_rate' => $calculation['rate'], 'overridden' => $calculation['overridden'], 'cash_posting_id' => $cash->id,
                'reason' => $data['reason'], 'request_key' => $data['request_key'], 'fingerprint' => $fingerprint, 'created_by_user_id' => $actor->id]);
        }));
    }
}
