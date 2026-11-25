<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Models\Operational\TradeDocument;
use App\Models\Primary\User;
use App\Services\Finance\TradeDocumentAccess;
use App\Services\Tenancy\OperationalAccess;

final class PostAppSale
{
    public function handle(User $actor, array $input, string $source = 'sales-app'): TradeDocument
    {
        abort_unless(in_array($source, ['sales-app', 'customer-request'], true), 422);
        app(OperationalAccess::class)->authorize($actor, 'documents.save');
        app(TradeDocumentAccess::class)->authorizeKind($actor, 'sale', 'save');

        // The draft is an internal step: nothing persists if posting fails.
        return TradeDocument::transactional(function () use ($actor, $input, $source): TradeDocument {
            $document = app(CreateTradeDraft::class)->handle($actor, [...$input, 'kind' => 'sale'], source: $source);
            $document = TradeDocument::query()->lockForUpdate()->findOrFail($document->id);

            return $document->status === 'draft'
                ? app(SaveTradeDocument::class)->handle($actor, $document->id, (int) $document->version)
                : $document;
        });
    }
}
