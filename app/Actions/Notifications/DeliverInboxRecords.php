<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Models\Operational\NotificationEvent;
use App\Services\Notifications\DatabaseInboxChannel;
use Illuminate\Support\Facades\DB;

final class DeliverInboxRecords
{
    public function handle(string $id, string $tenantId, string $databaseId): void
    {
        abort_unless(tenant()?->id === $tenantId && operationalDatabase()?->id === $databaseId, 403);
        app(\App\Services\Database\OperationalDatabaseGuard::class)->require();
        abort_unless(tenant()->fresh()->isActive(), 403);
        $database = operationalDatabase()->fresh();
        abort_unless($database->type === \App\Enums\DatabaseType::OPERATIONAL, 403);
        abort_unless($database->tenant_id === $tenantId && $database->status === \App\Enums\DatabaseStatus::ACTIVE, 403);
        foreach (['primary' => tenant()->primaryDatabase(), 'operational' => $database] as $name => $registry) {
            abort_if($registry === null, 403);
            abort_unless($registry->status === \App\Enums\DatabaseStatus::ACTIVE, 403);
            $expected = app(\App\Services\Database\TenantConnectionFactory::class)->make($registry);
            foreach (['driver', 'database', 'host', 'port', 'username'] as $key) {
                if (array_key_exists($key, $expected)) {
                    abort_unless((string) DB::connection($name)->getConfig($key) === (string) $expected[$key], 403);
                }
            }
        }
        DB::connection('operational')->transaction(function () use ($id): void {
            $event = NotificationEvent::query()->lockForUpdate()->findOrFail($id);
            if ($event->delivered_at !== null) {
                return;
            }
            app(DatabaseInboxChannel::class)->deliver($event);
            $event->delivered_at = now();
            $event->save();
        });
    }
}
