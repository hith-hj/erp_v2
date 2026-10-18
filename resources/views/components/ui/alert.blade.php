{{--
    Inline message.

      <x-ui.alert type="success">{{ __('Saved.') }}</x-ui.alert>
      <x-ui.alert type="danger" dismissible>…</x-ui.alert>

    `dismissible` renders an Alpine-controlled close button; the panel itself is
    the Alpine state, so no id juggling is needed.
--}}
@props(['type' => 'info', 'title' => null, 'dismissible' => false])

@php
    $tones = [
        'info' => ['ring-sky-200 bg-sky-50 text-sky-900 dark:ring-sky-900 dark:bg-sky-950/60 dark:text-sky-200', 'info-circle'],
        'success' => ['ring-emerald-200 bg-emerald-50 text-emerald-900 dark:ring-emerald-900 dark:bg-emerald-950/60 dark:text-emerald-200', 'check-circle'],
        'warning' => ['ring-amber-200 bg-amber-50 text-amber-900 dark:ring-amber-900 dark:bg-amber-950/60 dark:text-amber-200', 'exclamation-triangle'],
        'danger' => ['ring-red-200 bg-red-50 text-red-900 dark:ring-red-900 dark:bg-red-950/60 dark:text-red-200', 'x-circle'],
    ];

    [$tone, $iconName] = $tones[$type] ?? $tones['info'];
@endphp

<div
    @if ($dismissible) x-data="{ open: true }" x-show="open" x-transition.opacity @endif
    {{ $attributes->class(['flex items-start gap-3 rounded-lg px-4 py-3 text-sm ring-1 ring-inset', $tone]) }}
    role="{{ $type === 'danger' ? 'alert' : 'status' }}"
>
    <x-ui.icon :name="$iconName" class="mt-0.5 size-4 shrink-0" />

    <div class="min-w-0 flex-1">
        @if ($title)
            <p class="font-semibold">{{ $title }}</p>
        @endif

        <div @class(['mt-0.5' => $title !== null])>{{ $slot }}</div>
    </div>

    @if ($dismissible)
        <button type="button" @click="open = false"
                class="-m-1 shrink-0 rounded p-1 opacity-70 transition hover:opacity-100"
                aria-label="{{ __('app.common.close') }}">
            <x-ui.icon name="x-lg" class="size-4" />
        </button>
    @endif
</div>
