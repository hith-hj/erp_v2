<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Models\Operational\TradeBill;
use App\Models\Operational\TradeCreditApplication;
use App\Models\Operational\TradeDocument;
use App\Models\Operational\TradeReturn;
use App\Models\Primary\User;
use App\Services\Finance\TradeCreditBalance;
use App\Services\Tenancy\OperationalAccess;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ApplyTradeCredit
{
    public function handle(User $actor, string $targetId, array $input): TradeCreditApplication
    {
        app(OperationalAccess::class)->authorize($actor, 'documents.apply-credit');
        app(\App\Services\Finance\TradeDocumentAccess::class)->authorizeRecord($actor, $targetId, 'apply-credit');
        $data = Validator::make($input, [
            'return_id' => ['required', 'ulid'], 'amount' => ['required', 'string', 'regex:/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,8})?$/D', 'not_regex:/^0(?:\.0+)?$/D'],
            'reason' => ['required', 'string', 'max:500'], 'request_key' => ['required', 'string', 'max:90', 'regex:/^[A-Za-z0-9_-]+$/D'],
        ])->validate();
        $fingerprint = hash('sha256', json_encode([$actor->id, $targetId, $data], JSON_THROW_ON_ERROR));

        return app(\App\Services\Finance\TradeRetry::class)->run(TradeCreditApplication::class, $data['request_key'], $fingerprint, fn () => TradeDocument::transactional(function () use ($actor, $targetId, $data, $fingerprint): TradeCreditApplication {
            $return = TradeReturn::query()->findOrFail($data['return_id']);
            $documents = TradeDocument::query()->whereKey([$targetId, $return->trade_document_id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $source = $documents->get($return->trade_document_id);
            $target = $documents->get($targetId);
            abort_if($source === null || $target === null, 404);
            app(\App\Services\Finance\TradeDocumentAccess::class)->authorizeKind($actor, $source->kind, 'apply-credit');
            app(\App\Services\Finance\TradeDocumentAccess::class)->authorizeKind($actor, $target->kind, 'apply-credit');
            if ($existing = TradeCreditApplication::query()->where('request_key', $data['request_key'])->first()) {
                if (! hash_equals($existing->fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['request_key' => __('This request key was already used with different data.')]);
                }

                return $existing;
            }
            if ($source->partner_id !== $target->partner_id || $source->kind !== $target->kind || $source->currency_id !== $target->currency_id) {
                throw ValidationException::withMessages(['return_id' => __('Credit requires the same partner, transaction role and currency.')]);
            }
            $bill = TradeBill::query()->where('trade_document_id', $targetId)->lockForUpdate()->firstOrFail();
            $amount = BigDecimal::of($data['amount']);
            if ($amount->isGreaterThan($bill->outstanding) || $amount->isGreaterThan(app(TradeCreditBalance::class)->remaining($return))) {
                throw ValidationException::withMessages(['amount' => __('Amount exceeds available credit or outstanding balance.')]);
            }
            $application = TradeCreditApplication::create(['reason' => $data['reason'], 'request_key' => $data['request_key'], 'trade_return_id' => $return->id, 'trade_bill_id' => $bill->id,
                'amount' => (string) $amount->toScale(8), 'fingerprint' => $fingerprint, 'created_by_user_id' => $actor->id]);
            $bill->outstanding = (string) BigDecimal::of($bill->outstanding)->minus($amount)->toScale(8);
            $bill->save();

            return $application;
        }));
    }
}
