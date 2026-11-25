<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Services\Notifications\InboxPublisher;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class DeliverInboxEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public string $eventId, public string $tenantId, public string $databaseId) {}

    public function backoff(): array
    {
        return [10, 30, 120, 300];
    }

    public function handle(InboxPublisher $publisher): void
    {
        // TenantAwareQueue restores and clears the captured tenant/database envelope.
        $publisher->deliver($this->eventId, $this->tenantId, $this->databaseId);
    }
}
