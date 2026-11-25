<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\Operational\CustomerRequest;
use App\Models\Operational\NotificationEvent;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;

final class RecordInboxEvent
{
    public function handle(User $actor, CustomerRequest $document, string $kind): NotificationEvent
    {
        abort_unless(in_array($kind, ['customer-request.received', 'customer-request.accepted'], true), 422);
        app(OperationalAccess::class)->authorize($actor, $kind === 'customer-request.received' ? 'customer-app.create' : 'customer-orders.review');
        $document = CustomerRequest::query()->findOrFail($document->id);
        if ($kind === 'customer-request.received') {
            abort_unless($document->status === 'submitted', 422);
            abort_unless($document->created_by_user_id === $actor->id
                && app(\App\Services\Tenancy\CustomerAppAccess::class)->partnerId($actor, operationalDatabase()->id) === $document->partner_id, 403);
        } else {
            abort_unless($document->status === 'accepted' && $document->trade_document_id !== null, 422);
        }
        $key = $kind.':'.$document->id;

        return NotificationEvent::query()->firstOrCreate(['event_key' => $key], [
            'kind' => $kind, 'subject_id' => $document->id, 'actor_user_id' => $actor->id,
        ]);
    }
}
