<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Operational\OperationalModel;
use Illuminate\Database\Eloquent\Model;

/**
 * A tenant business record was created, changed, or deleted.
 *
 * Carries the model *and* the fields that moved, so listeners do not have to
 * re-diff it — and so a listener reacting to a change can see what changed
 * without querying again.
 *
 * Domain code (an ERP service approving an order, posting to a ledger) listens
 * for this instead of reaching into the model lifecycle, which keeps those
 * side effects out of the model and out of controllers.
 *
 * The audit trail does *not* flow through this event: audit rows must be
 * written inside the business transaction so a failure can block the write, and
 * an event handler runs after the model has already been persisted. Auditing is
 * handled by {@see \App\Models\Concerns\AuditsActivity} directly.
 */
final class OperationalRecordChanged
{
    /**
     * @param  Model  $model  the record, already persisted
     * @param  array<string, mixed>  $changes  attributes that moved
     */
    public function __construct(
        public readonly Model $model,
        public readonly string $action,
        public readonly array $changes,
    ) {}

    /**
     * Only dispatch for tenant business records — the audit model itself must
     * never raise this, or logging a change would log another change.
     */
    public static function eligibleFor(Model $model): bool
    {
        return $model instanceof OperationalModel;
    }
}
