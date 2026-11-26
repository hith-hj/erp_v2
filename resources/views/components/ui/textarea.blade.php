{{--
    Labelled textarea.

      <x-ui.textarea name="notes" :label="__('Notes')" rows="4" />
--}}
@props([
    'label' => null,
    'name' => null,
    'value' => null,
    'rows' => 4,
    'hint' => null,
    'error' => null,
    'id' => null,
])

@php
    $id ??= $name;
    $error ??= ($name && isset($errors)) ? $errors->first($name) : null;

    $field = 'block w-full rounded-lg border border-slate-300 bg-white text-sm text-slate-900 shadow-sm transition'
        .' placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-primary/40'
        .' disabled:cursor-not-allowed disabled:opacity-60'
        .' dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:placeholder:text-slate-500';
@endphp

<div class="w-full">
    @if ($label || ($hint && request()->routeIs('tenant.*')))
        <div class="ui-field-label mb-1 flex min-h-6 items-center gap-1">
            @if ($label)<label for="{{ $id }}" class="block text-xs font-medium text-slate-600 dark:text-slate-400">{{ $label }}</label>@endif
            @if ($hint && request()->routeIs('tenant.*'))<x-ui.help :text="$hint" :label="$label" />@endif
        </div>
    @endif

    <textarea
        id="{{ $id }}"
        rows="{{ $rows }}"
        @if ($name) name="{{ $name }}" @endif
        @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
        {{ $attributes->class($field.' px-3 py-2') }}
    >{{ $value ?? old($name ?? '') }}</textarea>

    @if ($error)
        <p id="{{ $id }}-error" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $error }}</p>
    @elseif ($hint && ! request()->routeIs('tenant.*'))
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $hint }}</p>
    @endif
</div>
