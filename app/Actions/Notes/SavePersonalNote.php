<?php

declare(strict_types=1);

namespace App\Actions\Notes;

use App\Models\Operational\PersonalNote;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class SavePersonalNote
{
    public function handle(User $actor, array $input, ?string $id = null): PersonalNote
    {
        // Personal metadata, independent of financial write permissions.
        app(OperationalAccess::class)->authorize($actor, 'notes.view');
        $data = Validator::make($input, [
            'operation' => ['required', Rule::in(['save', 'complete', 'cancel', 'delete'])],
            'name' => ['required_if:operation,save', 'string', 'max:150'],
            'description' => ['required_if:operation,save', 'string', 'max:5000'],
            'reminder_date' => ['required_if:operation,save', 'date_format:Y-m-d'],
            'version' => $id === null ? ['exclude'] : ['required', 'integer', 'min:1'],
        ])->validate();

        return PersonalNote::transactional(function () use ($actor, $data, $id): PersonalNote {
            if ($id === null) {
                abort_unless($data['operation'] === 'save', 422);

                return PersonalNote::create(['name' => $data['name'], 'description' => $data['description'], 'reminder_date' => $data['reminder_date'], 'created_by_user_id' => $actor->id, 'status' => 'active']);
            }
            // Ownership is mandatory even for administrators with wildcard permissions.
            $note = PersonalNote::query()->where('created_by_user_id', $actor->id)->lockForUpdate()->findOrFail($id);
            if ($data['operation'] === 'delete') {
                $note->saveWithVersion((int) $data['version']);
                $note->delete();

                return $note;
            }
            if ($note->status !== 'active') {
                throw ValidationException::withMessages(['note' => __('This note is already completed or cancelled.')]);
            }
            if ($data['operation'] === 'save') {
                if ($note->reminder_date !== $data['reminder_date']) {
                    $note->reminder_revision++;
                }
                $note->name = $data['name'];
                $note->description = $data['description'];
                $note->reminder_date = $data['reminder_date'];
            } else {
                $note->status = $data['operation'] === 'complete' ? 'completed' : 'cancelled';
            }
            $note->saveWithVersion((int) $data['version']);

            return $note;
        });
    }
}
