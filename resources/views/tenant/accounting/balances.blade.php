@extends('layouts.tenant')
@section('heading', __('Balance reports'))
@section('actions')
    @if (($kind === 'capital' && tenant_can('accounting.export')) || ($kind !== 'capital' && tenant_can('partners.export')))
        <x-ui.button :href="route('tenant.balance-reports.export', request()->query())" variant="secondary">{{ __('Export current page CSV') }}</x-ui.button>
    @endif
@endsection
@section('content')
<div class="space-y-4">
    <form method="GET" class="grid items-end gap-3 sm:grid-cols-3">
        @php
            $reportKinds = [];
            if (tenant_can('partners.view') && tenant_can('partner-finance.view')) { $reportKinds['customer'] = __('Customers'); $reportKinds['vendor'] = __('Vendors'); }
            if (tenant_can('accounting.view')) $reportKinds['capital'] = __('Capital');
        @endphp
        <x-ui.select name="kind" :label="__('Kind')" :options="$reportKinds" :value="$kind" />
        <x-ui.input name="cutoff" type="date" :label="__('Cutoff date')" :value="$cutoff" required />
        <x-ui.select name="currency_id" :label="__('Currency')" :options="$currencies" :value="request('currency_id')" :placeholder="__('All')" />
        <x-ui.input name="search" :label="__('Search')" :value="request('search')" />
        <x-ui.button type="submit">{{ __('Search') }}</x-ui.button>
    </form>
    <p class="text-sm text-slate-500">{{ __('Balances include posted origins and corrections through the cutoff. Drafts are excluded. Opening balances must be recorded; currencies are never combined.') }}</p>
    <x-ui.table>
        <x-slot:head><tr><x-ui.table.heading>{{ __('Name') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Currency') }}</x-ui.table.heading>@if ($kind !== 'capital')<x-ui.table.heading>{{ __('Partner owes us') }}</x-ui.table.heading><x-ui.table.heading>{{ __('We owe partner') }}</x-ui.table.heading>@endif<x-ui.table.heading>{{ $kind === 'capital' ? __('Net contributed capital') : __('Balance') }}</x-ui.table.heading></tr></x-slot:head>
        @forelse ($rows as $row)
            <x-ui.table.row><x-ui.table.cell>{{ $row['name'] }}</x-ui.table.cell><x-ui.table.cell>{{ $row['currency'] }}</x-ui.table.cell>@if ($kind !== 'capital')<x-ui.table.cell>{{ display_money($row['owed_to_us']) }}</x-ui.table.cell><x-ui.table.cell>{{ display_money($row['we_owe']) }}</x-ui.table.cell>@endif<x-ui.table.cell>{{ display_money($row['balance']) }}</x-ui.table.cell></x-ui.table.row>
        @empty
            <x-ui.table.row><x-ui.table.cell colspan="5">{{ __('No records found.') }}</x-ui.table.cell></x-ui.table.row>
        @endforelse
    </x-ui.table>
    @if ($partners)<x-ui.table.pagination :paginator="$partners" />@endif
</div>
@endsection
