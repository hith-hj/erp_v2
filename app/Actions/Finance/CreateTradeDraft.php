<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Models\Operational\Currency;
use App\Models\Operational\Inventory;
use App\Models\Operational\Material;
use App\Models\Operational\MaterialUnit;
use App\Models\Operational\Partner;
use App\Models\Operational\TradeDocument;
use App\Models\Operational\TradeLine;
use App\Models\Primary\User;
use App\Services\Finance\CustomerCatalogue;
use App\Services\Finance\DocumentAmounts;
use App\Services\Tenancy\OperationalAccess;
use Brick\Math\BigDecimal;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class CreateTradeDraft
{
    public function handle(User $actor, array $input, ?string $id = null): TradeDocument
    {
        app(OperationalAccess::class)->authorize($actor, $id === null ? 'documents.create' : 'documents.update');
        if ($id !== null) {
            app(\App\Services\Finance\TradeDocumentAccess::class)->authorizeRecord($actor, $id, 'update');
        }

        return $this->persist($actor, $input, $id, false);
    }

    public function createForCustomer(User $actor, array $input): TradeDocument
    {
        app(OperationalAccess::class)->authorize($actor, 'customer-app.create');
        $input = Arr::only($input, ['reference', 'note', 'request_key', 'lines']);
        $input['partner_id'] = app(\App\Services\Tenancy\CustomerAppAccess::class)->partnerId($actor, operationalDatabase()?->id) ?? abort(403);
        $input['kind'] = 'sale';

        return $this->persist($actor, $input, null, true);
    }

    private function persist(User $actor, array $input, ?string $id, bool $customerApp): TradeDocument
    {
        $decimal = ['required', 'string', 'regex:'.CustomerCatalogue::PRICE_PATTERN];
        $data = Validator::make($input, [
            'kind' => ['required', Rule::in(['purchase', 'sale'])],
            'partner_id' => ['required', 'ulid'], 'inventory_id' => $customerApp ? ['exclude'] : ['required', 'ulid'],
            'currency_id' => $customerApp ? ['exclude'] : ['required', 'ulid'], 'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:5000'], 'mark' => ['nullable', 'integer', 'between:-32768,32767'], 'level' => ['nullable', 'integer', 'between:-32768,32767'],
            'recorded_discount' => ['nullable', 'string', 'regex:/^(?:100|[0-9]{1,2})(?:\.[0-9]{1,8})?$/D'],
            'request_key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/D'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.material_id' => ['required', 'ulid'], 'lines.*.unit_id' => [$customerApp ? 'nullable' : 'required', 'ulid'],
            'lines.*.quantity' => [...$decimal, 'not_regex:/^0(?:\.0+)?$/D'], 'lines.*.price_card_id' => $customerApp ? ['exclude'] : ['nullable', 'ulid'],
            'lines.*.unit_price' => $customerApp ? ['exclude'] : ['nullable', 'string', 'regex:'.CustomerCatalogue::PRICE_PATTERN],
            ...($id === null ? [] : ['version' => ['required', 'integer', 'min:1']]),
        ])->validate();
        if (! $customerApp) {
            app(\App\Services\Finance\TradeDocumentAccess::class)->authorizeKind($actor, $data['kind'], $id === null ? 'create' : 'update');
        }
        $fingerprint = hash('sha256', json_encode($customerApp ? [$actor->id, 'customer-app', $data] : [$actor->id, $data], JSON_THROW_ON_ERROR));

        return app(\App\Services\Finance\TradeRetry::class)->run(TradeDocument::class, $data['request_key'], $fingerprint, fn () => TradeDocument::transactional(function () use ($actor, $data, $fingerprint, $id, $customerApp): TradeDocument {
            $editing = $id === null ? null : TradeDocument::query()->lockForUpdate()->findOrFail($id);
            if ($editing !== null) {
                app(\App\Services\Finance\TradeDocumentAccess::class)->authorizeKind($actor, $editing->kind, 'update');
            }
            if ($editing !== null && $editing->status !== 'draft') {
                throw ValidationException::withMessages(['record' => __('Only drafts can be edited.')]);
            }
            // Serializes same-partner draft creation and retry keys without touching stock.
            $partner = Partner::query()->lockForUpdate()->findOrFail($data['partner_id']);
            if ($id === null && ($existing = TradeDocument::withTrashed()->where('request_key', $data['request_key'])->first())) {
                if ($existing->trashed()) {
                    throw ValidationException::withMessages(['request_key' => __('This draft was deleted. Use a new request key.')]);
                }
                if (! hash_equals($existing->fingerprint, $fingerprint)) {
                    throw ValidationException::withMessages(['request_key' => __('This request key was already used with different data.')]);
                }

                return $existing;
            }
            $role = $data['kind'] === 'purchase' ? 'vendor' : 'customer';
            if (! $partner->is_active || ! $partner->types()->whereRaw('LOWER(code) = ?', [$role])->exists()) {
                throw ValidationException::withMessages(['partner_id' => $role === 'vendor'
                    ? __('Purchases require an active partner classified as Vendor (code VENDOR).')
                    : __('Sales require an active partner classified as Customer (code CUSTOMER).')]);
            }
            $catalogue = app(CustomerCatalogue::class);
            if ($customerApp) {
                ['inventory' => $inventory, 'currency' => $currency] = $catalogue->defaults(lock: true);
                if ($inventory === null || $currency === null) {
                    throw ValidationException::withMessages(['defaults' => __('The tenant must configure a default inventory and currency before accepting customer orders.')]);
                }
                $inventoryId = $inventory->id;
            } else {
                $inventoryId = Inventory::query()->where('is_active', true)->findOrFail($data['inventory_id'])->id;
                $currency = Currency::query()->findOrFail($data['currency_id']);
            }
            $amounts = app(DocumentAmounts::class);
            $lines = [];
            foreach ($data['lines'] as $index => $line) {
                $line = Arr::only($line, ['material_id', 'unit_id', 'quantity', 'unit_price', 'price_card_id']);
                if ($customerApp) {
                    $mapping = $catalogue->orderUnit($line['material_id'], $line['unit_id'] ?? null, $currency, $index);
                    $line['unit_id'] = $mapping->unit_id;
                    $line['unit_price'] = '0';
                } else {
                    Material::query()->where('is_active', true)->findOrFail($line['material_id']);
                    $mapping = MaterialUnit::query()->where('material_id', $line['material_id'])->where('unit_id', $line['unit_id'])->firstOrFail();
                }
                if (! $customerApp && ! empty($line['price_card_id'])) {
                    app(OperationalAccess::class)->authorize($actor, 'material-prices.view');
                    $card = \App\Models\Operational\MaterialPriceCard::query()->where('material_id', $line['material_id'])->where('unit_id', $line['unit_id'])
                        ->where('currency_id', $currency->id)->where('is_active', true)->sharedLock()->find($line['price_card_id']);
                    if ($data['kind'] !== 'sale' || $card === null) {
                        throw ValidationException::withMessages(['lines.'.$index.'.price_card_id' => __('Choose an active price card matching the material, unit and currency.')]);
                    }
                    $line['unit_price'] = $card->price;
                }
                if (! isset($line['unit_price']) || $line['unit_price'] === '') {
                    throw ValidationException::withMessages(['lines.'.$index.'.unit_price' => __('Enter a unit price or select a price card.')]);
                }
                unset($line['price_card_id']);
                $normalized = BigDecimal::of($line['quantity'])->multipliedBy($mapping->rate_to_default)->strippedOfTrailingZeros();
                if ($normalized->getScale() > 16 || $normalized->isGreaterThanOrEqualTo('1000000000000000000000000')) {
                    throw ValidationException::withMessages(['lines' => __('The normalized quantity exceeds supported precision.')]);
                }
                $lines[] = [...$line, 'default_unit_id' => $mapping->default_unit_id, 'conversion_rate' => $mapping->rate_to_default,
                    'normalized_quantity' => (string) $normalized, 'total' => $amounts->line($line['quantity'], $line['unit_price'])];
            }
            $attributes = [
                'kind' => $data['kind'], 'requires_pricing' => $customerApp, 'status' => 'draft', 'partner_id' => $partner->id,
                'inventory_id' => $inventoryId, 'currency_id' => $currency->id, 'currency_code' => $currency->code, 'currency_rate' => $currency->rate_to_default, 'rate_base_id' => Currency::query()->where('default_slot', 1)->value('id'),
                'reference' => $data['reference'] ?? null, 'note' => $data['note'] ?? null, 'mark' => $data['mark'] ?? 0, 'level' => $data['level'] ?? 0, 'recorded_discount' => $data['recorded_discount'] ?? null, 'total' => $amounts->total(array_column($lines, 'total')),
                'request_key' => $data['request_key'], 'fingerprint' => $fingerprint, 'created_by_user_id' => $actor->id,
            ];
            if ($editing === null) {
                $document = TradeDocument::create($attributes);
            } else {
                unset($attributes['request_key'], $attributes['fingerprint'], $attributes['created_by_user_id']);
                $document = $editing;
                $document->fill($attributes)->saveWithVersion((int) $data['version']);
                foreach (TradeLine::query()->where('trade_document_id', $id)->get() as $oldLine) {
                    $oldLine->delete();
                }
            }
            foreach ($lines as $line) {
                TradeLine::create([...$line, 'trade_document_id' => $document->id, 'created_by_user_id' => $actor->id]);
            }

            return $document;
        }));
    }
}
