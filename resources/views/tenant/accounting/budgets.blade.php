@extends('layouts.tenant')
@section('heading', __('Financial position'))
@section('actions')
    <x-ui.help :text="__('Saved as-of reports retain their inputs, exchange rates and inventory valuation using last price, average price or a manual total.')" />
@if(tenant_can('budgets.create'))<x-ui.button :href="route('tenant.budgets.create')">{{ __('Build position report') }}</x-ui.button>@endif @endsection
@section('content')
<div class="space-y-4">
    <x-ui.table><x-slot:head><tr><x-ui.table.heading>{{ __('Cutoff') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Reporting currency') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Net assets') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Created at') }}</x-ui.table.heading></tr></x-slot:head>
        @forelse($reports as $position)
            <x-ui.table.row><x-ui.table.cell><a href="{{ route('tenant.budgets.show', $position->id) }}" class="text-accent">{{ $position->cutoff }}</a></x-ui.table.cell><x-ui.table.cell>{{ $position->report['currency'] }}</x-ui.table.cell><x-ui.table.cell>{{ display_money($position->report['net_assets']) }}</x-ui.table.cell><x-ui.table.cell>{{ workspace_datetime($position->created_at) }}</x-ui.table.cell></x-ui.table.row>
        @empty<x-ui.table.row><x-ui.table.cell colspan="4">{{ __('No saved position reports.') }}</x-ui.table.cell></x-ui.table.row>@endforelse
    </x-ui.table>
    <x-ui.table.pagination :paginator="$reports" />
</div>
@endsection
