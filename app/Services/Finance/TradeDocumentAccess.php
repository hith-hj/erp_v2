<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Models\Operational\TradeDocument;
use App\Models\Primary\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

final class TradeDocumentAccess
{
    /** @return list<string> */
    public function kinds(User $actor, string $operation = 'view'): array
    {
        $gate = Gate::forUser($actor->fresh());

        return array_values(array_filter(['purchase', 'sale'], fn (string $kind): bool => $gate->allows('documents.'.$kind.'.'.$operation)));
    }

    public function authorizeKind(User $actor, string $kind, string $operation): void
    {
        abort_unless(in_array($kind, ['purchase', 'sale'], true), 403);
        Gate::forUser($actor->fresh())->authorize('documents.'.$kind.'.'.$operation);
    }

    /** Call after OperationalAccess has verified the active connection and actor. */
    public function authorizeRecord(User $actor, string $id, string $operation): void
    {
        $this->authorizeKind($actor, TradeDocument::query()->findOrFail($id)->kind, $operation);
    }

    public function scope(Builder $query, User $actor, string $operation = 'view'): Builder
    {
        return $query->whereIn('trade_documents.kind', $this->kinds($actor, $operation));
    }
}
