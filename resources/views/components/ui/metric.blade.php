@props(['label', 'value', 'icon' => 'info-circle', 'hint' => null])
<div {{ $attributes->class('ui-metric rounded-xl bg-white p-5 ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800') }}>
    <div class="flex items-center justify-between gap-3"><p class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ $label }} @if ($hint && request()->routeIs('tenant.*'))<x-ui.help :text="$hint" :label="$label" />@endif</p><x-ui.icon :name="$icon" class="text-accent" /></div>
    <p class="mt-3 break-words text-lg font-semibold tabular-nums text-slate-900 dark:text-white">{{ $value }}</p>
    @if ($hint && ! request()->routeIs('tenant.*'))<p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $hint }}</p>@endif
</div>
