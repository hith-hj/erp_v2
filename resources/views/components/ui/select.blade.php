{{--
    Labelled select.

      <x-ui.select name="status" :label="__('Status')" :options="['active' => __('Active')]" />

    `options` is a value => label map; pass `selected` to preselect (otherwise
    `old()` and the `value` prop are honoured, in that order).
--}}
@props([
    'label' => null,
    'name' => null,
    'options' => [],
    'selected' => null,
    'value' => null,
    'placeholder' => null,
    'hint' => null,
    'error' => null,
    'id' => null,
])

@php
    $id ??= $name;
    $error ??= ($name && isset($errors)) ? $errors->first($name) : null;
    $current = old($name ?? '', $value ?? $selected);

    $field = 'block w-full rounded-lg border border-slate-300 bg-white text-sm text-slate-900 shadow-sm transition'
        .' focus:outline-none focus:ring-2 focus:ring-primary/40'
        .' disabled:cursor-not-allowed disabled:opacity-60'
        .' dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100';
@endphp

<div class="w-full">
    @if ($label || ($hint && request()->routeIs('tenant.*')))
        <div class="ui-field-label mb-1 flex min-h-6 items-center gap-1">
            @if ($label)<label for="{{ $id }}" class="block text-xs font-medium text-slate-600 dark:text-slate-400">{{ $label }}</label>@endif
            @if ($hint && request()->routeIs('tenant.*'))<x-ui.help :text="$hint" :label="$label" />@endif
        </div>
    @endif

    <select
        id="{{ $id }}"
        @if ($name) name="{{ $name }}" @endif
        @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
        {{ $attributes->class($field.' px-3 py-2') }}
    >
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif

        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected((string) $current === (string) $optionValue)>
                {{ $optionLabel }}
            </option>
        @endforeach
    </select>

    @if ($error)
        <p id="{{ $id }}-error" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $error }}</p>
    @elseif ($hint && ! request()->routeIs('tenant.*'))
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $hint }}</p>
    @endif
</div>
