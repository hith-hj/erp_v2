@extends('layouts.tenant')
@section('heading', $run->reference ?: __('Production'))
@section('subtitle', $run->recipe->name.' · '.__(ucfirst($run->status)))
@section('actions')
    <x-ui.button size="sm" variant="ghost" :href="route('tenant.manufacturing.index')">{{ __('Manufacturing') }}</x-ui.button>
    @if(tenant_can('manufacturing.export'))<x-ui.button variant="secondary" onclick="window.print()">{{ __('Print') }}</x-ui.button>@endif
@endsection
@section('content')
<div class="space-y-3">
    @php
        $recordSections = ['details' => ['Record details', 'info-circle'], 'lines' => ['Consumption and output', 'boxes'], 'costs' => ['Cost snapshots', 'currency-exchange']];
        if (($run->status === 'posted' && tenant_can('manufacturing.reverse')) || ($run->status === 'draft' && tenant_can('manufacturing.delete'))) $recordSections['maintenance'] = ['Record maintenance', 'gear'];
    @endphp
    <x-ui.record-tabs :sections="$recordSections">
<x-ui.record-panel name="details">
    <section class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-900">
        <p class="break-all text-xs text-slate-500">{{ __('Reference') }}: {{ $run->id }}</p>
        <dl class="mt-5 grid gap-4 sm:grid-cols-3">
            <div class="rounded-lg bg-slate-50 p-4 dark:bg-slate-800"><dt class="text-xs text-slate-500">{{ __('Output quantity') }}</dt><dd class="mt-1 text-lg font-semibold">{{ display_decimal($run->quantity) }}</dd></div>
            <div class="rounded-lg bg-slate-50 p-4 dark:bg-slate-800"><dt class="text-xs text-slate-500">{{ __('Total cost') }}</dt><dd class="mt-1 text-lg font-semibold">{{ display_money($run->total_cost) }} {{ $run->currency_code }}</dd></div>
            <div class="rounded-lg bg-slate-50 p-4 dark:bg-slate-800"><dt class="text-xs text-slate-500">{{ __('Cost per output unit') }}</dt><dd class="mt-1 text-lg font-semibold">{{ display_money($run->unit_cost) }} {{ $run->currency_code }}</dd></div>
        </dl>
        @if($run->note)<p class="mt-4 whitespace-pre-line text-sm">{{ $run->note }}</p>@endif
        @if($run->reversal_reason)<p class="mt-4 text-sm text-red-600">{{ __('Reversal reason') }}: {{ $run->reversal_reason }}</p>@endif
    </section>
    @if ($shortages)
        <x-ui.alert type="warning" :title="__('Stock shortages before posting')">
            <ul class="space-y-1">
                @foreach ($shortages as $shortage)
                    <li>{{ $shortage['material'] }} · {{ $shortage['inventory'] }} · {{ __('Required') }}
                        <bdi>{{ display_decimal($shortage['required']) }} {{ $shortage['unit'] }}</bdi> · {{ __('Available quantity') }}
                        <bdi>{{ display_decimal($shortage['available']) }} {{ $shortage['unit'] }}</bdi>
                    </li>
                @endforeach
            </ul>
        </x-ui.alert>
    @endif
    <div class="flex flex-wrap gap-3">
        @if($run->status === 'draft' && tenant_can('manufacturing.post'))<form method="POST" action="{{ route('tenant.manufacturing.post', $run->id) }}">@csrf<input type="hidden" name="version" value="{{ $run->version }}"><x-ui.button type="submit">{{ __('Post production') }}</x-ui.button></form>@endif

    </div>

</x-ui.record-panel>
<x-ui.record-panel name="lines">
    <h2 class="font-semibold">{{ __('Consumption and output') }}</h2>
    <x-ui.table stacked :label="__('Consumption and output')">
        <x-slot:head><tr role="row">@foreach(['Material','Type','Inventory','Quantity','Total cost'] as $heading)<x-ui.table.heading>{{ __($heading) }}</x-ui.table.heading>@endforeach</tr></x-slot:head>
        @foreach($lines as $line)
            <x-ui.table.row><x-ui.table.cell mobile-wide>{{ $line->material->name }}</x-ui.table.cell><x-ui.table.cell :mobile-label="__('Type')">{{ $line->kind === 'output' ? __('Output') : __('Consumption') }}</x-ui.table.cell><x-ui.table.cell :mobile-label="__('Inventory')">{{ $line->inventory->name }}</x-ui.table.cell><x-ui.table.cell :mobile-label="__('Quantity')"><bdi>{{ display_decimal($line->quantity) }} {{ $line->unit->name }}</bdi></x-ui.table.cell><x-ui.table.cell :mobile-label="__('Total cost')"><bdi>{{ $line->kind === 'output' ? '—' : display_money($line->total_cost).' '.$run->currency_code }}</bdi></x-ui.table.cell></x-ui.table.row>
        @endforeach
    </x-ui.table>

</x-ui.record-panel>
<x-ui.record-panel name="costs">
    <x-ui.document-section :open="true" :title="__('Cost snapshots')">
        <x-ui.help :text="__('Costs use consumed quantities and the exchange rates accepted when this draft was created. No cashier payment is created.')" />
        @foreach($lines->where('kind', 'consumption') as $line)<p class="py-2 text-sm">{{ $line->material->name }}: <span dir="ltr">{{ display_decimal($line->quantity) }} × {{ display_money($line->unit_cost) }} × {{ display_decimal($line->accepted_rate) }} = {{ display_money($line->total_cost) }} {{ $run->currency_code }}</span></p>@endforeach
    </x-ui.document-section>

</x-ui.record-panel>
@if (isset($recordSections['maintenance']))
<x-ui.record-panel name="maintenance">
        @if($run->status === 'draft' && tenant_can('manufacturing.delete'))<form method="POST" action="{{ route('tenant.manufacturing.destroy', $run->id) }}">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $run->version }}"><x-ui.button type="submit" variant="outline-danger">{{ __('Delete draft') }}</x-ui.button></form>@endif
    @if($run->status === 'posted' && tenant_can('manufacturing.reverse'))
        <x-ui.document-section :open="true" :title="__('Reverse production')" :description="__('Removes the output and restores the consumed components. Enough output stock must remain.')">
            <form method="POST" action="{{ route('tenant.manufacturing.reverse', $run->id) }}" class="flex flex-wrap items-end gap-3">@csrf<input type="hidden" name="version" value="{{ $run->version }}"><x-ui.input name="reason" :label="__('Reason')" required/><x-ui.button type="submit" variant="outline-danger">{{ __('Reverse production') }}</x-ui.button></form>
        </x-ui.document-section>
    @endif

</x-ui.record-panel>
@endif
</x-ui.record-tabs>
</div>
@endsection
