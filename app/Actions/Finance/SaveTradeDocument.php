<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Actions\Inventory\PostStockMovement;
use App\Models\Operational\TradeBill;
use App\Models\Operational\TradeDocument;
use App\Models\Operational\TradeLine;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Validation\ValidationException;

final class SaveTradeDocument
{
    public function handle(User $actor, string $id, int $version): TradeDocument
    {
        app(OperationalAccess::class)->authorize($actor, 'documents.save');
        app(\App\Services\Finance\TradeDocumentAccess::class)->authorizeRecord($actor, $id, 'save');

        return TradeDocument::transactional(function () use ($actor, $id, $version): TradeDocument {
            $document = TradeDocument::query()->lockForUpdate()->findOrFail($id);
            app(\App\Services\Finance\TradeDocumentAccess::class)->authorizeKind($actor, $document->kind, 'save');
            if ($document->requires_pricing) {
                throw ValidationException::withMessages(['record' => __('Price this customer request before posting it.')]);
            }
            if ($document->status !== 'draft') {
                throw ValidationException::withMessages(['record' => __('Only drafts can be saved.')]);
            }
            $partner = \App\Models\Operational\Partner::query()->findOrFail($document->partner_id);
            $role = $document->kind === 'purchase' ? 'vendor' : 'customer';
            if (! $partner->is_active || ! $partner->types()->whereRaw('LOWER(code) = ?', [$role])->exists()) {
                throw ValidationException::withMessages(['partner_id' => $role === 'vendor'
                    ? __('Purchases require an active partner classified as Vendor (code VENDOR).')
                    : __('Sales require an active partner classified as Customer (code CUSTOMER).')]);
            }
            \App\Models\Operational\Currency::query()->findOrFail($document->currency_id);
            $lines = TradeLine::query()->where('trade_document_id', $id)->orderBy('material_id')->orderBy('id')->get();
            if ($lines->isEmpty()) {
                throw ValidationException::withMessages(['lines' => __('An empty document cannot be saved.')]);
            }
            foreach ($lines as $line) {
                $movement = app(PostStockMovement::class)->handle($actor, [
                    'kind' => $document->kind === 'purchase' ? 'receipt' : 'withdrawal',
                    'inventory_id' => $document->inventory_id, 'material_id' => $line->material_id,
                    'unit_id' => $line->unit_id, 'quantity' => $line->quantity,
                    'reason' => 'Trade document '.$id, 'request_key' => 'trade_'.$line->id,
                ]);
                if ($movement->conversion_rate !== $line->conversion_rate && ! \Brick\Math\BigDecimal::of($movement->conversion_rate)->isEqualTo($line->conversion_rate)) {
                    throw ValidationException::withMessages(['lines' => __('Unit configuration changed. Recreate the draft.')]);
                }
                $line->stock_movement_id = $movement->id;
                $line->save();
            }
            TradeBill::create(['trade_document_id' => $id, 'amount' => $document->total, 'outstanding' => $document->total, 'created_by_user_id' => $actor->id]);
            $document->status = 'saved';
            $document->saveWithVersion($version);

            return $document;
        });
    }
}
