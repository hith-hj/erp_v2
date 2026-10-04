{{--
    Checkbox with its label beside it (and a validation message below).

      <x-ui.checkbox name="remember" :label="__('app.auth.remember')" value="1" />
--}}
@props([
    'label' => null,
    'name' => null,
    'value' => '1',
    'checked' => null,
    'id' => null,
])

@php
    $id ??= $name;
    $errors ??= null;
    $error = ($name && $errors) ? $errors->first($name) : null;
    $isChecked = $checked ?? old($name ?? '') != '';
@endphp

<div class="w-full">
    <label for="{{ $id }}" class="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
        <input
            id="{{ $id }}"
            @if ($name) name="{{ $name }}" @endif
            type="checkbox"
            value="{{ $value }}"
            @checked($isChecked)
            {{ $attributes->class([
                'size-4 shrink-0 rounded border-slate-300 bg-white text-primary accent-primary',
                'border-red-400 dark:border-red-700' => $error,
                'dark:border-slate-600 dark:bg-slate-800' => true,
            ]) }}
        >

        @if ($label)
            <span>{{ $label }}</span>
        @endif
    </label>

    @if ($error)
        <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $error }}</p>
    @endif
</div>
