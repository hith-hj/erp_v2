<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Actions\Inventory\PostStockMovement;
use App\Models\Operational\TradeBill;
use App\Models\Operational\TradeDocument;
use App\Models\Operational\TradeLine;
use App\Models\Operational\TradeReturn;
use App\Models\Operational\TradeReturnLine;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ReturnTradeMaterials
{
    public function handle(User $actor, string $documentId, array $input): TradeReturn
    {
        app(OperationalAccess::class)->authorize($actor, 'documents.return');
        app(\App\Services\Finance\TradeDocumentAccess::class)->authorizeRecord($actor, $documentId, 'return');
        $data = Validator::make($input, [
            'mode' => ['required', Rule::in(['credit', 'refund'])],
            'reason' => ['required', 'string', 'max:500'],
            'request_key' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9_-]+$/D'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.line_id' => ['required', 'ulid', 'distinct'],
            'lines.*.quantity' => ['required', 'string', 'regex:/^(?:0|[1-9][0-9]{0,15})(?:\.[0-9]{1,8})?$/D', 'not_regex:/^0(?:\.0+)?$/D'],
            'refund' => ['nullable', 'array'],
            'refund.cashier_id' => ['nullable', 'required_if:mode,refund', 'ulid'],
            'refund.amount' => ['nullable', 'required_if:mode,refund', 'string'],
            'refund.rate' => ['nullable', 'string'],
        ])->validate();
        $fingerprint = hash('sha256', json_encode([$actor->id, $documentId, $data], JSON_THROW_ON_ERROR));

        return app(\App\Services\Finance\TradeRetry::class)->run(TradeReturn::class, $data['request_key'], $fingerprint, fn () => TradeDocument::transactional(function () use ($actor, $documentId, $data, $fingerprint): TradeReturn {
            $document = TradeDocument::query()->lockForUpdate()->findOrFail($documentId);
            app(\App\Services\Finance\TradeDocumentAccess::class)->authorizeKind($actor, $document->kind, 'return');
            if ($existing = TradeReturn::query()->where('request_key', $data['request_key'])->first()) {
                if (! hash_equals($existing->fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['request_key' => __('This request key was already used with different data.')]);
                }

                return $existing;
            }
            if (! in_array($document->status, ['saved', 'checked', 'audited'], true)) {
                throw ValidationException::withMessages(['record' => __('Save the document before returning materials.')]);
            }
            $bill = TradeBill::query()->where('trade_document_id', $documentId)->lockForUpdate()->firstOrFail();
            $requested = collect($data['lines'])->keyBy('line_id');
            $lines = TradeLine::query()->where('trade_document_id', $documentId)->whereKey($requested->keys())->orderBy('material_id')->orderBy('id')->get();
            if ($lines->count() !== $requested->count()) {
                throw ValidationException::withMessages(['lines' => __('Select lines belonging to this document.')]);
            }
            $total = BigDecimal::zero();
            $prepared = [];
            foreach ($lines as $line) {
                $prior = TradeReturnLine::query()->where('trade_line_id', $line->id)->get(['quantity', 'amount']);
                $previousQuantity = BigDecimal::zero();
                $previousAmount = BigDecimal::zero();
                foreach ($prior as $entry) {
                    $previousQuantity = $previousQuantity->plus($entry->quantity);
                    $previousAmount = $previousAmount->plus($entry->amount);
                }
                $quantity = BigDecimal::of($requested[$line->id]['quantity']);
                $cumulative = $previousQuantity->plus($quantity);
                if ($cumulative->isGreaterThan($line->quantity)) {
                    throw ValidationException::withMessages(['lines' => __('Return quantity exceeds the remaining original quantity.')]);
                }
                // Cumulative rounding preserves the original rounded total across fractional returns.
                $cumulativeAmount = $cumulative->isEqualTo($line->quantity)
                    ? BigDecimal::of($line->total)
                    : $cumulative->multipliedBy($line->unit_price)->toScale(8, RoundingMode::HalfUp);
                $amount = $cumulativeAmount->minus($previousAmount);
                $total = $total->plus($amount);
                $prepared[] = [$line, (string) $quantity, (string) $amount->toScale(8)];
            }
            $remaining = BigDecimal::of($bill->outstanding)->minus($total);
            $credit = $remaining->isNegative() ? $remaining->negated() : BigDecimal::zero();
            $return = TradeReturn::create([
                'trade_document_id' => $documentId, 'mode' => $data['mode'], 'amount' => (string) $total->toScale(8),
                'credit_amount' => (string) $credit->toScale(8), 'reason' => $data['reason'],
                'request_key' => $data['request_key'], 'fingerprint' => $fingerprint, 'created_by_user_id' => $actor->id,
            ]);
            foreach ($prepared as [$line, $quantity, $amount]) {
                $movement = app(PostStockMovement::class)->handle($actor, [
                    'kind' => $document->kind === 'purchase' ? 'withdrawal' : 'receipt',
                    'inventory_id' => $document->inventory_id, 'material_id' => $line->material_id,
                    'unit_id' => $line->unit_id, 'quantity' => $quantity,
                    'reason' => $data['reason'], 'request_key' => 'tradereturn_'.$return->id.'_'.$line->id,
                ]);
                if (! BigDecimal::of($movement->conversion_rate)->isEqualTo($line->conversion_rate)
                    || $movement->default_unit_id !== $line->default_unit_id) {
                    throw ValidationException::withMessages(['lines' => __('The original unit conversion must be preserved.')]);
                }
                TradeReturnLine::create(['trade_return_id' => $return->id, 'trade_line_id' => $line->id,
                    'quantity' => $quantity, 'amount' => $amount, 'stock_movement_id' => $movement->id, 'created_by_user_id' => $actor->id]);
            }
            $bill->outstanding = (string) ($remaining->isNegative() ? BigDecimal::zero() : $remaining)->toScale(8);
            $bill->save();
            if ($data['mode'] === 'refund') {
                if ($credit->isZero()) {
                    throw ValidationException::withMessages(['mode' => __('This return has no paid amount to refund.')]);
                }
                try {
                    app(SettleTradeBill::class)->handle($actor, $documentId, [
                        ...$data['refund'], 'reason' => $data['reason'], 'request_key' => 'refund_'.$data['request_key'],
                    ], $return->id);
                } catch (ValidationException $exception) {
                    $errors = [];
                    foreach ($exception->errors() as $key => $messages) {
                        $errors[in_array($key, ['cashier_id', 'amount', 'rate'], true) ? 'refund.'.$key : $key] = $messages;
                    }
                    throw ValidationException::withMessages($errors);
                }
            }

            return $return;
        }));
    }
}
