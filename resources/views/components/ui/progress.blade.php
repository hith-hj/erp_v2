{{--
    Quota / capacity bar.

      <x-ui.progress :value="$used" :max="$limit" :label="__('Materials')" />

    The bar turns into a warning once it passes 80% of the limit and into a
    danger state at 100%, which is how the plan limits read in the console.
--}}
@props(['value' => 0, 'max' => 0, 'label' => null, 'showValue' => true])

@php
    $max = max((int) $max, 0);
    $value = max((int) $value, 0);
    $percent = $max > 0 ? min(100, (int) round($value / $max * 100)) : ($value > 0 ? 100 : 0);

    $tone = $percent >= 100 ? 'bg-red-500' : ($percent >= 80 ? 'bg-amber-500' : 'bg-primary');
@endphp

<div {{ $attributes->class('w-full') }}>
    @if ($label || $showValue)
        <div class="mb-1 flex items-baseline justify-between gap-3 text-xs">
            <span class="font-medium text-slate-600 dark:text-slate-400">{{ $label }}</span>

            @if ($showValue)
                <span class="tabular-nums text-slate-500 dark:text-slate-400">
                    {{ number_format($value) }}@if ($max > 0) / {{ number_format($max) }}@endif
                </span>
            @endif
        </div>
    @endif

    <div class="h-2 w-full overflow-hidden rounded-full bg-slate-200 dark:bg-slate-800"
         role="progressbar"
         aria-label="{{ $label ?: __('Progress') }}"
         aria-valuemin="0"
         aria-valuemax="{{ $max > 0 ? $max : 100 }}"
         aria-valuenow="{{ $value }}">
        <div class="h-full rounded-full transition-[width] duration-300 {{ $tone }}"
             style="width: {{ $percent }}%"></div>
    </div>
</div>
