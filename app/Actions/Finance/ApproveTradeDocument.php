<?php

declare(strict_types=1);

namespace App\Actions\Finance;

use App\Models\Operational\TradeDocument;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Validation\ValidationException;

final class ApproveTradeDocument
{
    public function handle(User $actor, string $id, string $operation, int $version): TradeDocument
    {
        abort_unless(in_array($operation, ['check', 'audit'], true), 403);
        app(OperationalAccess::class)->authorize($actor, 'documents.'.$operation);
        app(\App\Services\Finance\TradeDocumentAccess::class)->authorizeRecord($actor, $id, $operation);

        return TradeDocument::transactional(function () use ($actor, $id, $operation, $version): TradeDocument {
            $document = TradeDocument::query()->lockForUpdate()->findOrFail($id);
            app(\App\Services\Finance\TradeDocumentAccess::class)->authorizeKind($actor, $document->kind, $operation);
            $required = $operation === 'check' ? 'saved' : 'checked';
            if ($document->status !== $required) {
                throw ValidationException::withMessages(['record' => __('The document is not ready for this approval.')]);
            }
            $document->status = $operation === 'check' ? 'checked' : 'audited';
            $document->saveWithVersion($version);

            return $document;
        });
    }
}
