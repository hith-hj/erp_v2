{{-- Table body cell — see `x-ui.table`. `numeric` aligns and tabulates figures. --}}
@props(['numeric' => false, 'muted' => false])

<td {{ $attributes->class([
    'px-4 py-3 align-middle',
    'tabular-nums whitespace-nowrap text-end' => $numeric,
    'text-slate-500 dark:text-slate-400' => $muted,
]) }}>
    {{ $slot }}
</td>
