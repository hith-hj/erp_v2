<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Models\Operational\CustomerRequest;
use App\Models\Operational\CustomerRequestLine;
use App\Models\Operational\Partner;
use App\Models\Primary\User;
use App\Services\Finance\CustomerCatalogue;
use App\Services\Finance\TradeRetry;
use App\Services\Notifications\InboxPublisher;
use App\Services\Tenancy\CustomerAppAccess;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class SubmitCustomerRequest
{
    public function handle(User $actor, array $input): CustomerRequest
    {
        app(OperationalAccess::class)->authorize($actor, 'customer-app.create');
        $partnerId = app(CustomerAppAccess::class)->partnerId($actor, operationalDatabase()->id) ?? abort(403);
        $data = Validator::make($input, [
            'reference' => ['nullable', 'string', 'max:100'], 'note' => ['nullable', 'string', 'max:5000'],
            'request_key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/D'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.material_id' => ['required', 'ulid'], 'lines.*.unit_id' => ['nullable', 'ulid'],
            'lines.*.quantity' => ['required', 'string', 'regex:'.CustomerCatalogue::PRICE_PATTERN, 'not_regex:/^0(?:\.0+)?$/D'],
        ])->validate();
        // Whitelist nested fields too: prices supplied by a customer never enter the request.
        $data['lines'] = array_map(fn ($line) => \Illuminate\Support\Arr::only($line, ['material_id', 'unit_id', 'quantity']), $data['lines']);
        $fingerprint = hash('sha256', json_encode([$actor->id, $partnerId, $data], JSON_THROW_ON_ERROR));

        return app(TradeRetry::class)->run(CustomerRequest::class, $data['request_key'], $fingerprint, fn () => CustomerRequest::transactional(function () use ($actor, $partnerId, $data, $fingerprint): CustomerRequest {
            $partner = Partner::query()->lockForUpdate()->findOrFail($partnerId);
            if ($existing = CustomerRequest::query()->where('request_key', $data['request_key'])->first()) {
                if (! hash_equals($existing->fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['request_key' => __('This request key was already used with different data.')]);
                }

                return $existing;
            }
            abort_unless($partner->is_active && $partner->types()->whereRaw('LOWER(code) = ?', ['customer'])->exists(), 422);
            $catalogue = app(CustomerCatalogue::class);
            ['inventory' => $inventory] = $catalogue->defaults(lock: true);
            if ($inventory === null) {
                throw ValidationException::withMessages(['defaults' => __('Configure a default inventory before accepting customer requests.')]);
            }
            $lines = [];
            foreach ($data['lines'] as $index => $line) {
                $mapping = $catalogue->orderUnit($line['material_id'], $line['unit_id'] ?? null, $index);
                $lines[] = ['material_id' => $line['material_id'], 'unit_id' => $mapping->unit_id, 'quantity' => $line['quantity']];
            }
            $request = CustomerRequest::create([
                'partner_id' => $partnerId, 'inventory_id' => $inventory->id, 'status' => 'submitted',
                'reference' => $data['reference'] ?? null, 'note' => $data['note'] ?? null,
                'request_key' => $data['request_key'], 'fingerprint' => $fingerprint, 'created_by_user_id' => $actor->id,
            ]);
            foreach ($lines as $line) {
                CustomerRequestLine::create([...$line, 'customer_request_id' => $request->id, 'created_by_user_id' => $actor->id]);
            }
            app(InboxPublisher::class)->publish($actor, $request, 'customer-request.received');

            return $request;
        }));
    }
}
