<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Models\Operational\CustomerRequest;
use App\Models\Primary\User;
use App\Services\Notifications\InboxPublisher;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ReviewCustomerRequest
{
    public function handle(User $actor, string $id, array $input): CustomerRequest
    {
        app(OperationalAccess::class)->authorize($actor, 'customer-orders.review');
        $data = Validator::make($input, [
            'decision' => ['required', Rule::in(['accept', 'reject'])],
            'currency_id' => ['required_if:decision,accept', 'nullable', 'ulid'],
            'reason' => ['required_if:decision,reject', 'nullable', 'string', 'max:500'],
            'lines' => ['required_if:decision,accept', 'array', 'max:100'],
            'lines.*.id' => ['required', 'ulid', 'distinct'],
            'lines.*.unit_price' => ['nullable', 'string', 'regex:'.\App\Services\Finance\CustomerCatalogue::PRICE_PATTERN],
            'lines.*.price_card_id' => ['nullable', 'ulid'],
        ])->validate();
        if (isset($data['lines'])) {
            $data['lines'] = collect($data['lines'])->map(fn ($line) => \Illuminate\Support\Arr::only($line, ['id', 'unit_price', 'price_card_id']))->sortBy('id')->values()->all();
        }
        $fingerprint = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));

        return CustomerRequest::transactional(function () use ($actor, $id, $data, $fingerprint): CustomerRequest {
            $request = CustomerRequest::query()->lockForUpdate()->findOrFail($id);
            if ($request->status !== 'submitted') {
                if (! hash_equals($request->decision_fingerprint ?? '', $fingerprint)) {
                    throw ValidationException::withMessages(['decision' => __('This request has already been reviewed. Refresh the page.')]);
                }

                return $request;
            }
            if ($data['decision'] === 'accept') {
                $lines = $request->lines()->orderBy('id')->get();
                $prices = collect($data['lines'])->keyBy('id');
                if ($lines->isEmpty() || $lines->pluck('id')->sort()->values()->all() !== $prices->keys()->sort()->values()->all()) {
                    throw ValidationException::withMessages(['lines' => __('Price every requested line exactly once.')]);
                }
                $sale = app(PostAppSale::class)->handle($actor, [
                    'partner_id' => $request->partner_id, 'inventory_id' => $request->inventory_id, 'currency_id' => $data['currency_id'],
                    'request_key' => 'customer_request_'.$id, 'reference' => $request->reference, 'note' => $request->note,
                    'lines' => $lines->map(fn ($line) => [
                        'material_id' => $line->material_id, 'unit_id' => $line->unit_id, 'quantity' => $line->quantity,
                        'unit_price' => $prices[$line->id]['unit_price'] ?? null, 'price_card_id' => $prices[$line->id]['price_card_id'] ?? null,
                    ])->all(),
                ], 'customer-request');
                $request->trade_document_id = $sale->id;
                $request->status = 'accepted';
            } else {
                $request->status = 'rejected';
                $request->rejection_reason = $data['reason'];
            }
            $request->decision_fingerprint = $fingerprint;
            $request->reviewed_by_user_id = $actor->id;
            $request->reviewed_at = now();
            $request->saveWithVersion((int) $request->version);
            if ($request->status === 'accepted') {
                app(InboxPublisher::class)->publish($actor, $request, 'customer-request.accepted');
            }

            return $request;
        });
    }
}
