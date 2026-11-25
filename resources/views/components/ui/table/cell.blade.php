{{-- Table body cell — see `x-ui.table`. `numeric` aligns and tabulates figures. --}}
@props(['numeric' => false, 'muted' => false, 'mobileLabel' => null, 'mobileWide' => false])

<td role="cell" {{ $attributes->class([
    'px-4 py-3 align-middle',
    'tabular-nums whitespace-nowrap text-end' => $numeric,
    'text-slate-500 dark:text-slate-400' => $muted,
    'ui-table-wide-cell' => $mobileWide,
]) }}>
    @if ($mobileLabel)
        <span aria-hidden="true" class="ui-cell-label hidden">{{ $mobileLabel }}</span>
    @endif
    {{ $slot }}
</td>
