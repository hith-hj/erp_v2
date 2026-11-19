<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Models\Operational\TradeDocument;
use App\Models\Operational\TradeLine;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Validation\ValidationException;

final class DeleteTradeDraft
{
    public function handle(User $actor, string $id, int $version): void
    {
        app(OperationalAccess::class)->authorize($actor, 'documents.delete');
        app(\App\Services\Finance\TradeDocumentAccess::class)->authorizeRecord($actor, $id, 'delete');
        TradeDocument::transactional(function () use ($actor, $id, $version): void {
            $document = TradeDocument::query()->lockForUpdate()->findOrFail($id);
            app(\App\Services\Finance\TradeDocumentAccess::class)->authorizeKind($actor, $document->kind, 'delete');
            if ($document->status !== 'draft') {
                throw ValidationException::withMessages(['record' => __('Only drafts can be deleted.')]);
            }
            $document->saveWithVersion($version);
            foreach (TradeLine::query()->where('trade_document_id', $id)->get() as $line) {
                $line->delete();
            }
            $document->delete();
        });
    }
}
