<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Models\Operational\Cashier;
use App\Models\Operational\Currency;
use App\Models\Operational\TradeBill;
use App\Models\Operational\TradeDocument;
use App\Models\Operational\TradeReturn;
use App\Models\Operational\TradeSettlement;
use App\Models\Primary\User;
use App\Services\Finance\DocumentAmounts;
use App\Services\Tenancy\OperationalAccess;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class SettleTradeBill
{
    public function handle(User $actor, string $documentId, array $input, ?string $returnId = null): TradeSettlement
    {
        app(OperationalAccess::class)->authorize($actor, $returnId === null ? 'documents.pay' : 'documents.refund');
        app(\App\Services\Finance\TradeDocumentAccess::class)->authorizeRecord($actor, $documentId, $returnId === null ? 'pay' : 'refund');
        $decimal = ['string', 'regex:/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,8})?$/D', 'not_regex:/^0(?:\.0+)?$/D'];
        $data = Validator::make($input, [
            'cashier_id' => ['required', 'ulid'], 'amount' => ['required', ...$decimal],
            'rate' => ['nullable', ...$decimal], 'reason' => ['required', 'string', 'max:500'],
            'request_key' => ['required', 'string', 'max:90', 'regex:/^[A-Za-z0-9_-]+$/D'],
        ])->validate();
        $fingerprint = hash('sha256', json_encode([$actor->id, $documentId, $data, $returnId], JSON_THROW_ON_ERROR));

        return app(\App\Services\Finance\TradeRetry::class)->run(TradeSettlement::class, $data['request_key'], $fingerprint, fn () => TradeDocument::transactional(function () use ($actor, $documentId, $data, $fingerprint, $returnId): TradeSettlement {
            $document = TradeDocument::query()->lockForUpdate()->findOrFail($documentId);
            app(\App\Services\Finance\TradeDocumentAccess::class)->authorizeKind($actor, $document->kind, $returnId === null ? 'pay' : 'refund');
            if ($existing = TradeSettlement::query()->where('request_key', $data['request_key'])->first()) {
                if (! hash_equals($existing->fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['request_key' => __('This request key was already used with different data.')]);
                }

                return $existing;
            }
            $bill = TradeBill::query()->where('trade_document_id', $documentId)->lockForUpdate()->firstOrFail();
            $cashier = Cashier::query()->where('is_active', true)->findOrFail($data['cashier_id']);
            // Lock the complete rate set in a deterministic order: base changes also lock currencies.
            $currencies = Currency::query()->orderBy('id')->lockForUpdate()->get();
            $base = $currencies->firstWhere('default_slot', 1);
            $cashCurrency = $currencies->firstWhere('id', $cashier->currency_id);
            $billCurrency = $currencies->firstWhere('id', $document->currency_id);
            if ($base === null || $cashCurrency === null || $billCurrency === null) {
                throw ValidationException::withMessages(['currency_id' => __('Configure the settlement currencies first.')]);
            }
            $same = $cashCurrency->id === $billCurrency->id;
            $amounts = app(DocumentAmounts::class);
            try {
                $suggestion = $same ? '1' : ($data['rate'] ?? $amounts->suggestedRate($cashCurrency->rate_to_default, $billCurrency->rate_to_default));
                $calculation = $amounts->settlement($data['amount'], $suggestion, $data['rate'] ?? null, $same);
            } catch (InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['rate' => __($exception->getMessage())]);
            }
            $credit = null;
            if ($returnId !== null) {
                $return = TradeReturn::query()->where('trade_document_id', $documentId)->findOrFail($returnId);
                $credit = app(\App\Services\Finance\TradeCreditBalance::class)->remaining($return);
            }
            $available = BigDecimal::of($credit ?? $bill->outstanding);
            $remaining = $available->minus($calculation['credited']);
            if ($remaining->isNegative()) {
                $values = [
                    'converted' => (string) BigDecimal::of($calculation['credited'])->strippedOfTrailingZeros(),
                    'available' => (string) $available->strippedOfTrailingZeros(),
                    'currency' => $billCurrency->code,
                ];
                throw ValidationException::withMessages(['amount' => $returnId === null
                    ? __('This payment converts to :converted :currency. The bill has :available :currency outstanding.', $values)
                    : __('This refund converts to :converted :currency. The available credit is :available :currency.', $values)]);
            }
            $posting = app(PostCash::class)->handle($actor, [
                'kind' => ($document->kind === 'purchase') === ($returnId === null) ? 'withdrawal' : 'deposit',
                'cashier_id' => $cashier->id, 'amount' => $data['amount'], 'reason' => $data['reason'],
                'request_key' => 'tradepay_'.$data['request_key'],
            ]);
            $settlement = TradeSettlement::create([
                'trade_bill_id' => $bill->id, 'trade_return_id' => $returnId, 'cash_posting_id' => $posting->id,
                'base_currency_id' => $base->id, 'cashier_currency_id' => $cashCurrency->id,
                'bill_currency_id' => $billCurrency->id, 'cashier_rate' => $cashCurrency->rate_to_default,
                'bill_rate' => $billCurrency->rate_to_default, 'accepted_rate' => $calculation['rate'],
                'overridden' => $calculation['overridden'], 'cashier_amount' => $calculation['amount'],
                'bill_amount' => $calculation['credited'], 'kind' => $returnId === null ? 'payment' : 'refund',
                'request_key' => $data['request_key'], 'fingerprint' => $fingerprint, 'created_by_user_id' => $actor->id,
            ]);
            if ($returnId === null) {
                $bill->outstanding = (string) $remaining->toScale(8);
                $bill->save();
            }

            return $settlement;
        }));
    }
}
