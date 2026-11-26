{{--
    Labelled text input with hint + validation message.

      <x-ui.input name="email" type="email" :label="__('app.auth.email')" />
      <x-ui.input name="search" icon="search" :placeholder="__('Search')" />

    `icon` is optional: it renders a leading Bootstrap glyph inside the field and
    pads the text with *logical* properties (`ps-9`), so the glyph stays on the
    leading edge in RTL as well as LTR. Without it the field is exactly a plain
    input.

    `name` doubles as the element id and as the key looked up in the error bag,
    so a failed `validate()` re-renders the field with its message and the
    invalid state without the page doing anything.
--}}
@props([
    'label' => null,
    'name' => null,
    'type' => 'text',
    'value' => null,
    'hint' => null,
    'error' => null,
    'id' => null,
    'icon' => null,
])

@php
    $id ??= $name;
    $error ??= ($name && isset($errors)) ? $errors->first($name) : null;

    // An icon sits *inside* the field, so the leading padding has to make room
    // for it; `px-3` and `ps-9` would both claim the same edge and the winner
    // would depend on stylesheet order rather than on intent.
    $field = 'block w-full rounded-lg bg-white text-sm text-slate-900 shadow-sm transition'
        .' placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-primary/40'
        .' disabled:cursor-not-allowed disabled:opacity-60'
        .' dark:bg-slate-800 dark:text-slate-100 dark:placeholder:text-slate-500'
        .' '.($error
            ? 'border border-red-400 focus:ring-red-400/40 dark:border-red-700'
            : 'border border-slate-300 dark:border-slate-700')
        .' '.($icon !== null ? 'pe-3 ps-9' : 'px-3')
        .' py-2'
        .(in_array($type, ['date', 'datetime-local', 'time', 'month', 'week'], true)
            ? ' [color-scheme:light] dark:[color-scheme:dark]' : '');
@endphp

<div class="w-full">
    @if ($label || ($hint && request()->routeIs('tenant.*')))
        <div class="ui-field-label mb-1 flex min-h-6 items-center gap-1">
            @if ($label)<label for="{{ $id }}" class="block text-xs font-medium text-slate-600 dark:text-slate-400">{{ $label }}</label>@endif
            @if ($hint && request()->routeIs('tenant.*'))<x-ui.help :text="$hint" :label="$label" />@endif
        </div>
    @endif

    <div class="relative">
        @if ($icon !== null)
            <span class="pointer-events-none absolute inset-y-0 start-0 flex justify-center items-center ps-3 text-slate-400 dark:text-slate-500">
                <x-ui.icon :name="$icon" class="" />
            </span>
        @endif

        <input
            id="{{ $id }}"
            @if ($name) name="{{ $name }}" @endif
            type="{{ $type }}"
            @if ($value !== null) value="{{ $value }}" @endif
            @if ($error) aria-invalid="true" aria-describedby="{{ $id }}-error" @endif
            {{ $attributes->merge(['autocomplete' => 'on'])->class($field) }}
        >
    </div>

    @if ($error)
        <p id="{{ $id }}-error" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $error }}</p>
    @elseif ($hint && ! request()->routeIs('tenant.*'))
        <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $hint }}</p>
    @endif
</div>
