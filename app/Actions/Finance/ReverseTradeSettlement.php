<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Models\Operational\Cashier;
use App\Models\Operational\CashPosting;
use App\Models\Operational\TradeBill;
use App\Models\Operational\TradeDocument;
use App\Models\Operational\TradeReturn;
use App\Models\Operational\TradeSettlement;
use App\Models\Operational\TradeSettlementReversal;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ReverseTradeSettlement
{
    public function handle(User $actor, string $documentId, array $input): TradeSettlementReversal
    {
        app(OperationalAccess::class)->authorize($actor, 'documents.correct');
        app(\App\Services\Finance\TradeDocumentAccess::class)->authorizeRecord($actor, $documentId, 'correct');
        app(OperationalAccess::class)->authorize($actor, 'cash-postings.reverse');
        $data = Validator::make($input, [
            'settlement_id' => ['required', 'ulid'], 'reason' => ['required', 'string', 'max:500'],
            'request_key' => ['required', 'string', 'max:90', 'regex:/^[A-Za-z0-9_-]+$/D'],
        ])->validate();
        $fingerprint = hash('sha256', json_encode([$actor->id, $documentId, $data], JSON_THROW_ON_ERROR));

        return app(\App\Services\Finance\TradeRetry::class)->run(TradeSettlementReversal::class, $data['request_key'], $fingerprint, fn () => TradeDocument::transactional(function () use ($actor, $documentId, $data, $fingerprint): TradeSettlementReversal {
            TradeDocument::query()->lockForUpdate()->findOrFail($documentId);
            $bill = TradeBill::query()->where('trade_document_id', $documentId)->lockForUpdate()->firstOrFail();
            $settlement = TradeSettlement::query()->where('trade_bill_id', $bill->id)->findOrFail($data['settlement_id']);
            if ($existing = TradeSettlementReversal::query()->where('request_key', $data['request_key'])->first()) {
                if (! hash_equals($existing->fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['request_key' => __('This request key was already used with different data.')]);
                }

                return $existing;
            }
            if (TradeSettlementReversal::query()->where('trade_settlement_id', $settlement->id)->exists()) {
                throw ValidationException::withMessages(['settlement_id' => __('This settlement was already reversed.')]);
            }
            if ($settlement->kind === 'payment' && TradeReturn::query()->where('trade_document_id', $documentId)->exists()) {
                throw ValidationException::withMessages(['settlement_id' => __('Payments on documents with returns cannot be reversed. Use the return credit or refund workflow.')]);
            }
            $original = CashPosting::query()->findOrFail($settlement->cash_posting_id);
            $cashier = Cashier::query()->where('is_active', true)->lockForUpdate()->findOrFail($original->cashier_id);
            if (CashPosting::query()->where('reverses_id', $original->id)->exists()) {
                throw ValidationException::withMessages(['settlement_id' => __('This cash posting was already reversed.')]);
            }
            $amount = BigDecimal::of($original->amount);
            $balance = BigDecimal::of($cashier->balance)->plus($original->kind === 'deposit' ? $amount->negated() : $amount);
            if ($balance->isNegative() || $balance->isGreaterThanOrEqualTo('1000000000000000000000000')) {
                throw ValidationException::withMessages(['amount' => __('The reversal exceeds available cash or supported balance precision.')]);
            }
            $cashier->balance = (string) $balance->strippedOfTrailingZeros();
            $cashier->save();
            $posting = CashPosting::create([
                'cashier_id' => $cashier->id, 'currency_id' => $original->currency_id, 'currency_code' => $original->currency_code,
                'kind' => 'reversal', 'amount' => $original->amount, 'reason' => $data['reason'],
                'request_key' => 'tradefix_'.$data['request_key'], 'fingerprint' => $fingerprint,
                'reverses_id' => $original->id, 'created_by_user_id' => $actor->id,
            ]);
            $reversal = TradeSettlementReversal::create([
                'trade_settlement_id' => $settlement->id, 'cash_posting_id' => $posting->id,
                'reason' => $data['reason'], 'request_key' => $data['request_key'], 'fingerprint' => $fingerprint, 'created_by_user_id' => $actor->id,
            ]);
            if ($settlement->kind === 'payment') {
                $bill->outstanding = (string) BigDecimal::of($bill->outstanding)->plus($settlement->bill_amount)->toScale(8);
                $bill->save();
            }

            return $reversal;
        }));
    }
}
