<?php

declare(strict_types=1);

namespace App\Actions\Notes;

use App\Models\Operational\NotificationEvent;
use App\Models\Operational\PersonalNote;
use App\Models\Primary\User;
use App\Services\Notifications\InboxPublisher;
use App\Services\Tenancy\OperationalAccess;
use App\Support\WorkspaceTime;

final class RecordNoteReminder
{
    public function handle(string $id): void
    {
        PersonalNote::transactional(function () use ($id): void {
            $note = PersonalNote::query()->lockForUpdate()->find($id);
            if ($note === null || $note->status !== 'active' || $note->reminder_date > WorkspaceTime::now()->toDateString()
                || (int) $note->recorded_revision === (int) $note->reminder_revision) {
                return;
            }
            $owner = User::query()->where('is_active', true)->find($note->created_by_user_id);
            if ($owner === null || ! $owner->canAccessDatabase(operationalDatabase())) {
                return;
            }
            app(OperationalAccess::class)->authorize($owner, 'notes.view');
            $event = NotificationEvent::query()->firstOrCreate(['event_key' => 'note-reminder:'.$note->id.':'.$note->reminder_revision], [
                'kind' => 'note.reminder', 'subject_id' => $note->id, 'subject_revision' => $note->reminder_revision, 'actor_user_id' => $owner->id,
            ]);
            $note->recorded_revision = $note->reminder_revision;
            $note->saveWithVersion((int) $note->version);
            app(InboxPublisher::class)->afterCommit($event);
        });
    }
}
