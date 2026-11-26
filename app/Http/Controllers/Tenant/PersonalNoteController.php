<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Actions\Notes\SavePersonalNote;
use App\Http\Requests\Tenant\PersonalNoteRequest;
use App\Services\Notes\PersonalNotes;

final class PersonalNoteController
{
    public function index(PersonalNoteRequest $request, PersonalNotes $notes): mixed
    {
        if (! $request->expectsJson()) {
            return redirect()->route('tenant.dashboard', ['notes' => 1]);
        }

        return response()->json($notes->index($request->user('tenant'), $request->validated()))->header('Cache-Control', 'private, no-store');
    }

    public function show(PersonalNoteRequest $request, PersonalNotes $notes, string $note): mixed
    {
        $record = $notes->find($request->user('tenant'), $note);

        if (! $request->expectsJson()) {
            return redirect()->route('tenant.dashboard', ['note' => $record->id]);
        }

        return response()->json(['record' => $record])->header('Cache-Control', 'private, no-store');
    }

    public function save(PersonalNoteRequest $request, SavePersonalNote $save, ?string $note = null): mixed
    {
        $record = $save->handle($request->user('tenant'), $request->validated(), $note);

        return response()->json(['record' => $record])->header('Cache-Control', 'private, no-store');
    }
}
