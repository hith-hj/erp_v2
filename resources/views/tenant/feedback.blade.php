@extends('layouts.tenant')
@section('heading', __('feedback.title'))
@section('content')
    <div class="mx-auto max-w-7xl space-y-6">
        <p class="text-sm text-slate-600 dark:text-slate-400">{{ __('feedback.intro') }}</p>
        @can('feedback.create')
            <x-ui.card>
                <form method="POST" action="{{ route('tenant.feedback.store') }}" class="space-y-4">
                    @csrf
                    <x-ui.select name="kind" :label="__('feedback.kind')" :options="__('feedback.kinds')" :selected="old('kind', 'bug')" required />
                    <x-ui.input name="subject" :label="__('feedback.subject')" :value="old('subject')" maxlength="160" required />
                    <x-ui.textarea name="description" :label="__('feedback.description')" :hint="__('feedback.hint')" :value="old('description')" rows="6" maxlength="10000" required />
                    <x-ui.button type="submit">{{ __('feedback.submit') }}</x-ui.button>
                </form>
            </x-ui.card>
        @endcan
        <h2 class="text-base font-semibold">{{ __('feedback.history') }}</h2>
        @forelse ($records as $record)
            <x-ui.card>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="font-semibold">{{ $record->subject }}</h3>
                    <x-ui.badge>{{ __('feedback.statuses.'.$record->status) }}</x-ui.badge>
                </div>
                <p class="mt-2 text-xs text-slate-500">{{ __('feedback.kinds.'.$record->kind) }} · {{ workspace_datetime($record->created_at, 'Y-m-d H:i') }}</p>
                <p class="mt-3 whitespace-pre-wrap break-words text-sm">{{ $record->description }}</p>
            </x-ui.card>
        @empty
            <x-ui.empty-state icon="chat-left-text" :title="__('feedback.empty')" />
        @endforelse
        <x-ui.table.pagination :paginator="$records" />
    </div>
@endsection
