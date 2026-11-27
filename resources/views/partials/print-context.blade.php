<div class="print-context hidden" aria-hidden="true">
    <x-company-logo class="size-10" />
    <p class="font-semibold">{{ $brand['name'] }}@if ($dbChip) · {{ $dbChip->name }}@endif</p>
    <p>{{ __('printing.generated') }} · {{ now(\App\Support\WorkspaceTime::zone())->format('Y-m-d H:i T') }}</p>
    <p>{{ __('printing.scope') }}</p>
    @hasSection('print-filters')
        @yield('print-filters')
    @else
    @php($printFilters = request()->only(['search', 'kind', 'from', 'to', 'cutoff', 'cashier_id', 'expense_id', 'type', 'inventory_id', 'material_id']))
    @if ($printFilters)
        <dl>
            @foreach ($printFilters as $key => $value)
                @if (is_string($value) && $value !== '')<div><dt class="inline">{{ __('printing.filters.'.$key) }}: </dt><dd class="inline">{{ $value }}</dd></div>@endif
            @endforeach
        </dl>
    @endif
    @endif
</div>
