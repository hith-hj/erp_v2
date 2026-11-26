<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Models\Operational\CustomerRequest;
use App\Models\Operational\NotificationEvent;
use App\Models\Primary\User;
use Illuminate\Support\Facades\DB;
use Throwable;

final class InboxPublisher
{
    public function publish(User $actor, CustomerRequest $document, string $kind): void
    {
        $event = app(\App\Actions\Notifications\RecordInboxEvent::class)->handle($actor, $document, $kind);
        $this->afterCommit($event);
    }

    public function afterCommit(NotificationEvent $event): void
    {
        $tenantId = tenant()->id;
        $databaseId = operationalDatabase()->id;
        DB::connection('operational')->afterCommit(function () use ($event, $tenantId, $databaseId): void {
            try {
                $this->deliver($event->id, $tenantId, $databaseId);
            } catch (Throwable $exception) {
                report($exception);
                // A durable undelivered event survives even if enqueueing is unavailable.
                try {
                    \App\Jobs\DeliverInboxEvent::dispatch($event->id, $tenantId, $databaseId)->onConnection('inbox-delivery');
                } catch (Throwable $queueException) {
                    report($queueException);
                }
            }
        });
    }

    public function deliver(string $id, string $tenantId, string $databaseId): void
    {
        app(\App\Actions\Notifications\DeliverInboxRecords::class)->handle($id, $tenantId, $databaseId);
    }
}
