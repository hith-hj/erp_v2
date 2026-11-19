@extends('layouts.central')
@section('heading', __('feedback.inbox'))
@section('content')
    <div class="space-y-5">
        <form method="GET" class="flex items-end gap-3">
            <div class="w-64"><x-ui.select name="status" :label="__('feedback.status')" :options="__('feedback.statuses')" :selected="request('status')" :placeholder="__('feedback.all')" /></div>
            <x-ui.button type="submit">{{ __('Search') }}</x-ui.button>
        </form>
        @forelse ($records as $record)
            <x-ui.card>
                <h2 class="font-semibold">{{ $record->subject }}</h2>
                <p class="mt-2 text-sm">{{ $record->tenant?->name }} · {{ $record->reporter_name }} · {{ $record->reporter_email }}</p>
                <p class="mt-2 text-xs text-slate-500">{{ __('feedback.kinds.'.$record->kind) }} · {{ $record->created_at->format('Y-m-d H:i') }} · {{ $record->id }}</p>
                <p class="my-4 whitespace-pre-wrap break-words text-sm">{{ $record->description }}</p>
                <form method="POST" action="{{ route('central.feedback.update', $record) }}" class="flex items-end gap-3">
                    @csrf @method('PATCH')
                    <div class="w-64"><x-ui.select :name="'status'" :id="'status-'.$record->id" :label="__('feedback.status')" :options="__('feedback.statuses')" :selected="$record->status" /></div>
                    <x-ui.button type="submit" variant="secondary">{{ __('feedback.update') }}</x-ui.button>
                </form>
            </x-ui.card>
        @empty
            <x-ui.empty-state icon="chat-left-text" :title="__('feedback.empty')" />
        @endforelse
        <x-ui.table.pagination :paginator="$records" />
    </div>
@endsection
