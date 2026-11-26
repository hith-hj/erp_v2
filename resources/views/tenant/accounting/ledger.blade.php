@extends('layouts.tenant')
@section('heading', __('Cash ledger'))
@section('print-filters')
    <p>{{ __('From') }} <bdi>{{ substr($from, 0, 10) }}</bdi> · {{ __('To') }} <bdi>{{ substr($to, 0, 10) }}</bdi>
        · {{ $cashiers[$cashierId] ?? __('All cashiers') }} · {{ __('Currency') }}
        <bdi>{{ collect($currencies)->only([...array_keys($opening), ...array_keys($closing)])->implode(', ') ?: __('All') }}</bdi></p>
@endsection
@section('actions')
        <x-ui.help :text="__('Opening and closing balances are reconstructed from dated cash postings. Transfers between cashiers cancel in the all-cashiers total.')" />
    @include('tenant.partners.cash-actions')
    @if(tenant_can('ledgers.export'))<x-ui.button variant="secondary" :href="route('tenant.ledgers.export', request()->only('from','to','cashier_id'))">{{ __('Export CSV') }}</x-ui.button><x-ui.button variant="secondary" onclick="window.print()">{{ __('Print') }}</x-ui.button>@endif
@endsection
@section('content')
<div class="space-y-4" x-data="recordTabs(['entry', 'view'], @js(old('rows') ? 'entry' : 'view'))" @if(old('rows')) x-init="select('entry')" @endif x-on:submit="preserveSection($event)">
    <div role="tablist" aria-label="{{ __('Cash ledger') }}" class="flex gap-1 border-b border-slate-200 dark:border-slate-800 print:hidden">
        @foreach(['entry' => 'Entry', 'view' => 'View entries'] as $key => $label)
            <button type="button" role="tab" id="ledger-tab-{{ $key }}" aria-controls="ledger-panel-{{ $key }}" x-ref="tab-{{ $key }}"
                    :aria-selected="active === '{{ $key }}'" :tabindex="active === '{{ $key }}' ? 0 : -1"
                    x-on:click="select('{{ $key }}')" x-on:keydown.arrow-right.prevent="move($event, '{{ $key }}')" x-on:keydown.arrow-left.prevent="move($event, '{{ $key }}')"
                    :class="active === '{{ $key }}' ? 'border-primary text-primary' : 'border-transparent text-slate-500'"
                    class="border-b-2 px-6 py-3 text-sm font-semibold">{{ __($label) }}</button>
        @endforeach
    </div>
    <section id="ledger-panel-entry" role="tabpanel" aria-labelledby="ledger-tab-entry" x-show="active === 'entry'" x-cloak class="print:hidden">
    @include('tenant.accounting.ledger-entries')
    </section>
    <section id="ledger-panel-view" role="tabpanel" aria-labelledby="ledger-tab-view" x-show="active === 'view'" class="space-y-4 print:!block">
    <form method="GET" class="ui-report-filters">
        <x-ui.input name="from" type="date" :label="__('From')" :value="request('from', substr($from, 0, 10))" />
        <x-ui.input name="to" type="date" :label="__('To')" :value="request('to', substr($to, 0, 10))" />
        <x-ui.select name="cashier_id" :label="__('Cashier')" :options="$cashiers" :value="$cashierId" :placeholder="__('All cashiers')" />
        <x-ui.button type="submit">{{ __('Filter') }}</x-ui.button>
    </form>
    <x-ui.table><x-slot:head><tr><x-ui.table.heading>{{ __('Currency') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Opening balance') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Closing balance') }}</x-ui.table.heading></tr></x-slot:head>
        @foreach(array_unique([...array_keys($opening), ...array_keys($closing)]) as $id)
            <x-ui.table.row><x-ui.table.cell>{{ $currencies[$id] }}</x-ui.table.cell><x-ui.table.cell>{{ display_money($opening[$id] ?? '0') }}</x-ui.table.cell><x-ui.table.cell>{{ display_money($closing[$id] ?? '0') }}</x-ui.table.cell></x-ui.table.row>
        @endforeach
    </x-ui.table>
    <x-ui.table><x-slot:head><tr><x-ui.table.heading>{{ __('Date / type') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Cashier') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Amount') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Cash change') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Reason') }}</x-ui.table.heading></tr></x-slot:head>
        @forelse($entries as $entry)
            <x-ui.table.row><x-ui.table.cell>{{ workspace_datetime($entry->created_at) }}<div class="text-xs">{{ __(ucfirst($entry->kind)) }} · {{ $entry->id }}</div></x-ui.table.cell><x-ui.table.cell>{{ $entry->cashier->name }}@if($entry->destination) → {{ $entry->destination->name }}@endif</x-ui.table.cell><x-ui.table.cell>{{ display_money($entry->amount) }} {{ $entry->currency_code }}</x-ui.table.cell><x-ui.table.cell>{{ display_money($entry->ledger_delta) }}</x-ui.table.cell><x-ui.table.cell>{{ $entry->reason }}
                @if(tenant_can('partners.view') && tenant_can('partner-finance.view') && $entry->partnerEntry)
                    <div><a class="text-primary hover:underline" href="{{ route('tenant.partners.show', ['record' => $entry->partnerEntry->partner_id, 'section' => 'partner-ledger']) }}">{{ $entry->partnerEntry->partner->name }}</a> · {{ __(ucfirst($entry->partnerEntry->role)) }} · {{ display_money($entry->partnerEntry->amount) }} {{ $entry->partnerEntry->currency_code }}</div>
                @endif
                @if($entry->reverses_id)<div class="text-xs">{{ __('Reverses') }} {{ $entry->reverses_id }}</div>@endif</x-ui.table.cell></x-ui.table.row>
        @empty<x-ui.table.row><x-ui.table.cell colspan="5">{{ __('No cash postings found.') }}</x-ui.table.cell></x-ui.table.row>@endforelse
    </x-ui.table>
    <x-ui.table.pagination :paginator="$entries" />
    </section>
</div>
@endsection
