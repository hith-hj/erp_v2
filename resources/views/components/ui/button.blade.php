{{--
    Shared button. Renders an `<a>` when `href` is set, a `<button>` otherwise.

      <x-ui.button>{{ __('Save') }}</x-ui.button>
      <x-ui.button variant="secondary" icon="arrows-clockwise">{{ __('Reload') }}</x-ui.button>
      <x-ui.button :href="route('...')" variant="ghost" size="sm">{{ __('Back') }}</x-ui.button>
--}}
@props([
    'variant' => 'primary',
    'size' => 'md',
    'icon' => null,
    'trailingIcon' => null,
    'href' => null,
    'type' => 'button',
])

@php
    $base = 'inline-flex shrink-0 items-center justify-center whitespace-nowrap rounded-lg font-medium transition'
        .' focus:outline-none focus-visible:ring-2 focus-visible:ring-primary/40 focus-visible:ring-offset-2'
        .' dark:focus-visible:ring-offset-slate-900 disabled:cursor-not-allowed disabled:opacity-60';

    $variants = [
        'primary' => 'bg-primary text-primary-fg shadow-sm hover:bg-primary/90 active:bg-primary',
        'secondary' => 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50'
            .' dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700',
        'ghost' => 'text-slate-600 hover:bg-slate-200/70 dark:text-slate-300 dark:hover:bg-slate-800',
        'danger' => 'bg-red-600 text-white shadow-sm hover:bg-red-700',
        'outline-danger' => 'border border-red-300 text-red-700 hover:bg-red-50'
            .' dark:border-red-900 dark:text-red-300 dark:hover:bg-red-950/50',
    ];

    $sizes = [
        'sm' => 'h-8 gap-1.5 px-3 text-xs',
        'md' => 'h-9 gap-2 px-3.5 text-sm',
        'lg' => 'h-11 gap-2 px-4 text-sm',
        'icon' => 'h-9 w-9',
    ];

    $classes = $base.' '.($variants[$variant] ?? $variants['primary']).' '.($sizes[$size] ?? $sizes['md']);
@endphp

@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>
        @if ($icon)<x-ui.icon :name="$icon" />@endif
        {{ $slot }}
        @if ($trailingIcon)<x-ui.icon :name="$trailingIcon" />@endif
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>
        @if ($icon)<x-ui.icon :name="$icon" class="" />@endif
        {{ $slot }}
        @if ($trailingIcon)<x-ui.icon :name="$trailingIcon" class="size-4" />@endif
    </button>
@endif
