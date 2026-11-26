@extends('layouts.tenant')
@section('heading', __('Notifications'))
@php($unreadOnly = request('filter') === 'unread')
@php($inboxFilters = $unreadOnly ? ['filter' => 'unread'] : [])
@section('actions')
    @if ($unreadCount)
        <form method="POST" action="{{ route('tenant.notifications.read-all', $inboxFilters) }}">
            @csrf @method('PATCH')
            <x-ui.button type="submit" variant="secondary">{{ __('Mark all as read') }}</x-ui.button>
        </form>
    @endif
@endsection
@section('content')
<div class="space-y-4">
    <nav aria-label="{{ __('Notification filters') }}" class="flex flex-wrap items-center gap-2">
        <x-ui.button :href="route('tenant.notifications.index')" :variant="$unreadOnly ? 'secondary' : 'primary'" :aria-current="$unreadOnly ? null : 'page'">{{ __('All') }}</x-ui.button>
        <x-ui.button :href="route('tenant.notifications.index', ['filter' => 'unread'])" :variant="$unreadOnly ? 'primary' : 'secondary'" :aria-current="$unreadOnly ? 'page' : null">{{ __('Unread notifications') }} ({{ $unreadCount }})</x-ui.button>
    </nav>
    <div class="space-y-3">
        @forelse ($notifications as $notification)
            <article @class(['flex flex-wrap items-center justify-between gap-3 rounded-lg border p-4', 'border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900' => $notification['read_at'] !== null, 'border-primary/40 bg-primary/5 dark:border-primary/60 dark:bg-primary/10' => $notification['read_at'] === null])>
                <div class="min-w-0 space-y-1">
                    <h2 class="flex flex-wrap items-center gap-2 font-semibold">
                        {{ $notification['title'] }}
                        @if ($notification['read_at'] === null)<x-ui.badge tone="info">{{ __('Unread') }}</x-ui.badge>@endif
                    </h2>
                    <time class="text-sm text-slate-600 dark:text-slate-300" datetime="{{ \Illuminate\Support\Carbon::parse($notification['created_at'])->toIso8601String() }}">{{ workspace_datetime($notification['created_at']) }}</time>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @if ($notification['url'])
                        <x-ui.button :href="$notification['url']" variant="secondary" x-on:click="@if($notification['kind'] === 'note.reminder') $event.preventDefault(); $dispatch('open-personal-notes', { id: @js($notification['subject_id']) }) @endif">
                            {{ match ($notification['kind']) { 'note.reminder' => __('View personal note'), 'customer-request.received' => __('Review customer request'), default => __('View customer request') } }}
                        </x-ui.button>
                    @endif
                    @if ($notification['read_at'] === null)
                        <form method="POST" action="{{ route('tenant.notifications.read', ['notification' => $notification['id'], ...$inboxFilters]) }}">
                            @csrf @method('PATCH')
                            <x-ui.button type="submit" variant="ghost">{{ __('Mark as read') }}</x-ui.button>
                        </form>
                    @endif
                </div>
            </article>
        @empty
            <x-ui.empty-state icon="bell" :title="$unreadOnly ? __('You have no unread notifications.') : __('No notifications yet.')" />
        @endforelse
    </div>
    <x-ui.table.pagination :paginator="$notifications" />
</div>
@endsection
