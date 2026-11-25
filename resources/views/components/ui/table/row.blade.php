{{-- Table body row — see `x-ui.table`. --}}
<tr role="row" {{ $attributes->class('transition hover:bg-slate-50 dark:hover:bg-slate-800/50') }}>
    {{ $slot }}
</tr>
