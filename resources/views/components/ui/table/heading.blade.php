{{-- Table header cell — see `x-ui.table`. --}}
@props(['sort' => null, 'defaultSort' => 'name', 'align' => 'start'])
@php
    $active = $sort && request('sort', $defaultSort) === $sort;
    if (trim(strip_tags((string) $slot)) === __('Actions')) {
        $attributes = $attributes->merge(['data-print-actions' => '']);
    }
@endphp
<th scope="col" role="columnheader" @if ($sort) aria-sort="{{ $active ? (request('direction', 'asc') === 'asc' ? 'ascending' : 'descending') : 'none' }}" @endif {{ $attributes->class(['px-4 py-3 font-semibold whitespace-nowrap', 'text-end' => $align === 'end', 'text-start' => $align !== 'end']) }}>
    @if ($sort)
        <a class="inline-flex items-center gap-2 rounded focus:outline-none focus:ring-2 focus:ring-primary" href="{{ request()->fullUrlWithQuery(['sort' => $sort, 'direction' => $active && request('direction', 'asc') === 'asc' ? 'desc' : 'asc', 'page' => null]) }}">{{ $slot }} <span aria-hidden="true">{{ $active ? (request('direction', 'asc') === 'asc' ? '↑' : '↓') : '↕' }}</span></a>
    @else
        {{ $slot }}
    @endif
</th>
