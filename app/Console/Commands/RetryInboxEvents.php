<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\DatabaseStatus;
use App\Models\Central\Tenant;
use App\Models\Operational\NotificationEvent;
use App\Services\Notifications\InboxPublisher;
use App\Services\Tenancy\TenantAwareQueue;
use Illuminate\Console\Command;
use Throwable;

final class RetryInboxEvents extends Command
{
    protected $signature = 'inbox:retry {--tenant= : Required tenant ULID} {--database= : Optional operational database ULID}';

    protected $description = 'Retry durable internal notification events without replaying business operations';

    public function handle(InboxPublisher $publisher, TenantAwareQueue $context): int
    {
        $tenant = Tenant::query()->whereKey($this->option('tenant'))->first();
        if ($tenant === null || ! $tenant->isActive()) {
            $this->error('Specify an active --tenant.');

            return self::FAILURE;
        }
        $databases = $tenant->operationalDatabases()->where('status', DatabaseStatus::ACTIVE)
            ->when($this->option('database'), fn ($q, $id) => $q->whereKey($id))->get();
        if ($databases->isEmpty()) {
            $this->error('No active operational database matched this tenant.');

            return self::FAILURE;
        }
        $failed = false;
        try {
            foreach ($databases as $database) {
                $context->restoreFromPayload([TenantAwareQueue::TENANT_PAYLOAD_KEY => $tenant->id, TenantAwareQueue::OPERATIONAL_DATABASE_PAYLOAD_KEY => $database->id]);
                foreach (NotificationEvent::query()->whereNull('delivered_at')->lazyById(200) as $event) {
                    try {
                        $publisher->deliver($event->id, $tenant->id, $database->id);
                    } catch (Throwable $exception) {
                        report($exception);
                        $failed = true;
                        $this->error('An event remains pending: '.$event->id);
                    }
                }
            }
        } finally {
            $context->restoreFromPayload([]);
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
