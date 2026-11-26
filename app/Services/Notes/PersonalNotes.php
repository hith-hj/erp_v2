<?php

declare(strict_types=1);

namespace App\Services\Notes;

use App\Models\Operational\PersonalNote;
use App\Models\Primary\User;
use App\Services\Tenancy\OperationalAccess;

final class PersonalNotes
{
    public function index(User $actor, array $filters): array
    {
        app(OperationalAccess::class)->authorize($actor, 'notes.view');
        $query = PersonalNote::query()->where('created_by_user_id', $actor->id)
            ->when($filters['status'] ?? 'active', fn ($q, $status) => $status === 'all' ? $q : $q->where('status', $status));
        $calendar = [];
        if (! empty($filters['month'])) {
            $month = \Illuminate\Support\Carbon::createFromFormat('!Y-m', $filters['month']);
            $query->whereBetween('reminder_date', [$month->toDateString(), $month->copy()->endOfMonth()->toDateString()]);
            $calendar = (clone $query)->selectRaw('reminder_date, COUNT(*) as aggregate')->groupBy('reminder_date')->pluck('aggregate', 'reminder_date')->all();
        }
        $records = $query->when($filters['day'] ?? null, fn ($q, $day) => $q->where('reminder_date', $day))
            ->orderBy('reminder_date')->orderByDesc('id')->paginate(25)->withQueryString();

        return compact('records', 'calendar');
    }

    public function find(User $actor, string $id): PersonalNote
    {
        app(OperationalAccess::class)->authorize($actor, 'notes.view');

        return PersonalNote::query()->where('created_by_user_id', $actor->id)->findOrFail($id);
    }
}
