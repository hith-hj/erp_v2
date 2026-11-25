<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Models\Operational\CustomerRequest;
use App\Models\Operational\NotificationEvent;
use App\Models\Primary\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Database delivery is idempotent and committed as one operational transaction. */
class DatabaseInboxChannel
{
    public function deliver(NotificationEvent $event): void
    {
        abort_unless(in_array($event->kind, ['customer-request.received', 'customer-request.accepted'], true), 422);
        $document = CustomerRequest::query()->find($event->subject_id);
        if ($document === null) {
            return;
        }
        $database = operationalDatabase();
        $query = User::query()->where('is_active', true)
            ->whereHas('databases', fn ($q) => $q->where('tenant_database_id', $database->id))
            ->with(['roles.permissions', 'permissions']);
        if ($event->kind === 'customer-request.accepted') {
            $query->whereKey($document->created_by_user_id);
        }
        foreach ($query->lazyById(200) as $recipient) {
            $staff = $event->kind === 'customer-request.received';
            if ($staff && ! $recipient->hasPermission('customer-orders.review')) {
                continue;
            }
            if (! $staff && app(\App\Services\Tenancy\CustomerAppAccess::class)->partnerId($recipient, $database->id) !== $document->partner_id) {
                continue;
            }
            DB::connection('operational')->table('inbox_notifications')->insertOrIgnore([
                'id' => (string) Str::ulid(), 'event_id' => $event->id, 'recipient_user_id' => $recipient->id,
                'audience' => $staff ? 'staff' : 'customer', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
}
