<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Notes\RecordNoteReminder;
use App\Enums\DatabaseStatus;
use App\Models\Central\Tenant;
use App\Models\Operational\PersonalNote;
use App\Services\Tenancy\TenantAwareQueue;
use App\Support\WorkspaceTime;
use Illuminate\Console\Command;
use Throwable;

final class SendNoteReminders extends Command
{
    protected $signature = 'notes:remind {--tenant= : Optional active tenant ULID} {--database= : Optional operational database ULID, requires tenant}';

    protected $description = 'Deliver due and missed personal note reminders once per scheduled date revision';

    public function handle(TenantAwareQueue $context, RecordNoteReminder $reminders): int
    {
        if ($this->option('database') && ! $this->option('tenant')) {
            $this->error('--database requires --tenant.');

            return self::FAILURE;
        }
        $tenants = Tenant::query()->when($this->option('tenant'), fn ($q, $id) => $q->whereKey($id));
        $matched = false;
        $failed = false;
        try {
            foreach ($tenants->lazyById(100) as $tenant) {
                if (! $tenant->isActive()) {
                    continue;
                }
                foreach ($tenant->operationalDatabases()->where('status', DatabaseStatus::ACTIVE)
                    ->when($this->option('database'), fn ($q, $id) => $q->whereKey($id))->lazyById(100) as $database) {
                    $matched = true;
                    try {
                        $context->restoreFromPayload([TenantAwareQueue::TENANT_PAYLOAD_KEY => $tenant->id, TenantAwareQueue::OPERATIONAL_DATABASE_PAYLOAD_KEY => $database->id]);
                        $schema = \Illuminate\Support\Facades\DB::connection('operational')->getSchemaBuilder();
                        if (! $schema->hasTable('personal_notes') || ! $schema->hasColumn('notification_events', 'subject_revision')) {
                            $this->warn('Database '.$database->id.' requires operational migrations before reminders can run.');
                            $failed = $failed || (bool) ($this->option('tenant') || $this->option('database'));

                            continue;
                        }
                        // WorkspaceTime caches per HTTP request; refresh it for this scheduler scope.
                        request()->attributes->remove('workspace_timezone.'.$tenant->id);
                        foreach (PersonalNote::query()->where('status', 'active')->where('reminder_date', '<=', WorkspaceTime::now()->toDateString())
                            ->whereColumn('recorded_revision', '<', 'reminder_revision')->lazyById(200) as $note) {
                            $reminders->handle($note->id);
                        }
                        // Recover failed note deliveries even without a separate queue worker.
                        foreach (\App\Models\Operational\NotificationEvent::query()->where('kind', 'note.reminder')->whereNull('delivered_at')->lazyById(200) as $event) {
                            app(\App\Services\Notifications\InboxPublisher::class)->deliver($event->id, $tenant->id, $database->id);
                        }
                    } catch (Throwable $exception) {
                        report($exception);
                        $this->error('Reminder scan failed for database '.$database->id.'.');
                        $failed = true;
                    }
                }
            }
        } finally {
            $context->restoreFromPayload([]);
        }
        if (! $matched && ($this->option('tenant') || $this->option('database'))) {
            $this->error('No active tenant/database matched.');

            return self::FAILURE;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
