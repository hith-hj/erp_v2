{{--
    One line inside `x-ui.dropdown`.

      <x-ui.dropdown.item :href="route('tenant.profile')" icon="person">{{ __('Profile') }}</x-ui.dropdown.item>
      <x-ui.dropdown.item :action="route('tenant.logout')" method="POST" icon="box-arrow-right" danger>{{ __('Sign out') }}</x-ui.dropdown.item>

    `action` + `method` render a small form (with `@csrf`) so a sign-out stays a
    proper POST/DELETE instead of a GET link.
--}}
@props([
    'href' => null,
    'action' => null,
    'method' => 'POST',
    'icon' => null,
    'danger' => false,
])

@php
    $classes = 'flex w-full items-center gap-2 px-3 py-2 text-start text-sm transition'
        .' '.($danger
            ? 'text-red-600 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-950/50'
            : 'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-700/70');
@endphp

@if ($action !== null)
    <form method="POST" action="{{ $action }}" class="w-full">
        @csrf

        @if (! in_array(strtoupper($method), ['POST'], true))
            @method($method)
        @endif

        <button type="submit" {{ $attributes->class($classes) }}>
            @if ($icon)<x-ui.icon :name="$icon" class="size-4 shrink-0" />@endif
            <span class="truncate">{{ $slot }}</span>
        </button>
    </form>
@elseif ($href !== null)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>
        @if ($icon)<x-ui.icon :name="$icon" class="size-4 shrink-0" />@endif
        <span class="truncate">{{ $slot }}</span>
    </a>
@else
    <button type="button" {{ $attributes->class($classes) }}>
        @if ($icon)<x-ui.icon :name="$icon" class="size-4 shrink-0" />@endif
        <span class="truncate">{{ $slot }}</span>
    </button>
@endif
