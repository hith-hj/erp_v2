@extends('layouts.tenant')
@section('heading', __('Balance reports'))
@section('print-filters')
    <p>{{ __(['customer' => 'Customers', 'vendor' => 'Vendors', 'capital' => 'Capital'][$kind]) }}
        · {{ __('Cutoff date') }} <bdi>{{ $cutoff }}</bdi>
        · {{ __('Currency') }} <bdi>{{ $currencies[request('currency_id')] ?? __('All') }}</bdi>
        @if (request()->filled('search')) · {{ __('Search') }} <bdi>{{ request('search') }}</bdi>@endif
    </p>
@endsection
@section('actions')
    <x-ui.help :label="__('Balance reports')" :text="__('Balances include posted origins and corrections through the cutoff. Drafts are excluded. Opening balances must be recorded; currencies are never combined.')" />
    @if ($kind !== 'capital')
        <x-ui.help :label="__('Direct cash movements')" :text="__('Partner balances include direct receipts and payments outside trade documents, with reversals through the cutoff. Customer and vendor accounts remain separate.')" />
    @endif
    @if (($kind === 'capital' && tenant_can('accounting.export')) || ($kind !== 'capital' && tenant_can('partners.export')))
        <x-ui.button :href="route('tenant.balance-reports.export', request()->query())" variant="secondary">{{ __('Export current page CSV') }}</x-ui.button>
        <x-ui.button variant="secondary" onclick="window.print()">{{ __('Print current page') }}</x-ui.button>
    @endif
@endsection
@section('content')
<div class="space-y-4">
    <form method="GET" class="ui-report-filters">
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
    @include('tenant.accounting.balance-charts', ['chartGroups' => \App\Support\BalanceCharts::build($rows, $kind)])
    <x-ui.table>
        <x-slot:head><tr><x-ui.table.heading>{{ __('Name') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Currency') }}</x-ui.table.heading>@if ($kind !== 'capital')<x-ui.table.heading>{{ __('Partner owes us') }}</x-ui.table.heading><x-ui.table.heading>{{ __('We owe partner') }}</x-ui.table.heading>@endif<x-ui.table.heading>{{ $kind === 'capital' ? __('Net contributed capital') : __('Balance') }}</x-ui.table.heading></tr></x-slot:head>
        @forelse ($rows as $row)
            <x-ui.table.row><x-ui.table.cell>{{ $row['name'] }}
                @if ($kind !== 'capital')
                    <details class="mt-1 text-sm text-slate-500 dark:text-slate-400"><summary class="cursor-pointer">{{ __('Direct cash movements') }}</summary>
                        <p>{{ __('Direct receipts') }}: <span dir="ltr">{{ display_money($row['direct_received']) }} {{ $row['currency'] }}</span></p>
                        <p>{{ __('Direct payments') }}: <span dir="ltr">{{ display_money($row['direct_paid']) }} {{ $row['currency'] }}</span></p>
                    </details>
                @endif
            </x-ui.table.cell><x-ui.table.cell>{{ $row['currency'] }}</x-ui.table.cell>@if ($kind !== 'capital')<x-ui.table.cell>{{ display_money($row['owed_to_us']) }}</x-ui.table.cell><x-ui.table.cell>{{ display_money($row['we_owe']) }}</x-ui.table.cell>@endif<x-ui.table.cell>{{ display_money($row['balance']) }}</x-ui.table.cell></x-ui.table.row>
        @empty
            <x-ui.table.row><x-ui.table.cell colspan="5">{{ __('No records found.') }}</x-ui.table.cell></x-ui.table.row>
        @endforelse
    </x-ui.table>
    @if ($partners)<x-ui.table.pagination :paginator="$partners" />@endif
</div>
@endsection
