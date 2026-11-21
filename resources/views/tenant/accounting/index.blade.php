@extends('layouts.tenant')
@section('heading', __('Accounting'))
@section('actions')
    @if(tenant_can('accounting.export'))<x-ui.button variant="secondary" :href="route('tenant.accounting.export', request()->only('from','to','expense_id','search'))">{{ __('Export CSV') }}</x-ui.button><x-ui.button variant="secondary" onclick="window.print()">{{ __('Print') }}</x-ui.button>@endif
    @foreach(\App\Services\Accounting\AccountingRules::KINDS as $kind => $ability)
        @if(tenant_can('accounting.'.$ability) && ($kind === 'allocation' ? tenant_can('accounts.view') : tenant_can('cash-postings.'.(in_array($kind, ['expense-receipt','capital-contribution']) ? 'deposit' : 'withdrawal'))))
            <x-ui.button variant="secondary" :href="route('tenant.accounting.create', ['kind' => $kind])">{{ __(\App\Services\Accounting\AccountingRules::LABELS[$kind]) }}</x-ui.button>
        @endif
    @endforeach
    <x-ui.help :text="__('Allocations are cost classifications only. Payments and capital movements affect cash. Correct entries with linked reversals.')" />
@endsection
@section('content')
<div class="space-y-4">
    <form method="GET" class="grid gap-3 sm:grid-cols-5 items-end">
        <x-ui.input name="from" type="date" :label="__('From')" :value="request('from')" />
        <x-ui.input name="to" type="date" :label="__('To')" :value="request('to')" />
        <x-ui.select name="expense_id" :label="__('Expense category')" :options="$expenses" :value="request('expense_id')" :placeholder="__('All')" />
        <x-ui.input name="search" :label="__('Search')" :value="request('search')" />
        <x-ui.button type="submit">{{ __('Filter') }}</x-ui.button>
    </form>
    <x-ui.record-tabs :sections="['entries' => ['Entries', 'journal-text'], 'summary' => ['Summary', 'bar-chart'], 'capital' => ['Capital', 'bank']]">
    <x-ui.record-panel name="entries">
        <x-ui.table>
            <x-slot:head><tr><x-ui.table.heading>{{ __('Date / type') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Account') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Amount') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Reason') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Actions') }}</x-ui.table.heading></tr></x-slot:head>
            @forelse($entries as $entry)
                <x-ui.table.row>
                    <x-ui.table.cell>{{ workspace_datetime($entry->created_at) }}<div class="text-xs">{{ __(\App\Services\Accounting\AccountingRules::LABELS[$entry->kind]) }}</div><div class="text-xs font-mono">{{ $entry->id }}</div></x-ui.table.cell>
                    <x-ui.table.cell>{{ $entry->expense?->name ?? $entry->capital?->name }}
                        @if($entry->account)<div class="text-xs">{{ $entry->account->material->name }} · {{ $entry->account->accountType->name }}</div>@endif
                        @if($entry->cashPosting)<div class="text-xs">{{ $entry->cashPosting->cashier->name }}</div>@endif
                    </x-ui.table.cell>
                    <x-ui.table.cell>{{ display_money($entry->amount) }} {{ $entry->currency_code }}</x-ui.table.cell>
                    <x-ui.table.cell>{{ $entry->reason }}@if($entry->reverses_id)<div class="text-xs">{{ __('Reverses') }} {{ $entry->reverses_id }}</div>@endif</x-ui.table.cell>
                    <x-ui.table.cell>
                        @if($entry->reversal)<x-ui.badge>{{ __('Reversed') }}</x-ui.badge>
                        @elseif($entry->kind !== 'reversal' && tenant_can('accounting.reverse') && (!$entry->cash_posting_id || tenant_can('cash-postings.reverse')))
                            <form method="POST" action="{{ route('tenant.accounting.reverse', $entry->id) }}" class="space-y-2" data-confirm="{{ __('Reverse this accounting entry?') }}">
                                @csrf<input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::ulid() }}">
                                <x-ui.input name="reason" :id="'reverse-'.$entry->id" :label="__('Reversal reason')" required maxlength="500" />
                                <x-ui.button type="submit" variant="danger">{{ __('Reverse') }}</x-ui.button>
                            </form>
                        @endif
                    </x-ui.table.cell>
                </x-ui.table.row>
            @empty<x-ui.table.row><x-ui.table.cell colspan="5">{{ __('No accounting entries found.') }}</x-ui.table.cell></x-ui.table.row>@endforelse
        </x-ui.table>
        <x-ui.table.pagination :paginator="$entries" />
    </x-ui.record-panel>
    <x-ui.record-panel name="summary">
        <x-ui.help :text="__('Totals follow the selected dates and category. Allocations, cash expenses and capital remain separate; currencies are never added together.')" />
        <x-ui.table><x-slot:head><tr><x-ui.table.heading>{{ __('Currency') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Type') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Net amount') }}</x-ui.table.heading></tr></x-slot:head>
        @forelse($summary as $code => $values) @foreach($values as $kind => $amount)
            <x-ui.table.row><x-ui.table.cell>{{ $code }}</x-ui.table.cell><x-ui.table.cell>{{ __(\App\Services\Accounting\AccountingRules::LABELS[$kind]) }}</x-ui.table.cell><x-ui.table.cell>{{ display_money($amount) }}</x-ui.table.cell></x-ui.table.row>
        @endforeach @empty<x-ui.table.row><x-ui.table.cell colspan="3">{{ __('No accounting entries found.') }}</x-ui.table.cell></x-ui.table.row>@endforelse
        </x-ui.table>
    </x-ui.record-panel>
    <x-ui.record-panel name="capital">
        <x-ui.card :title="__('Capital')">
            <p>
            {{ $capital?->name ?? __('Configure capital before recording contributions or withdrawals.') }}
            <x-ui.help :text="__('Capital totals come from contributions, withdrawals and reversals. The name does not change cash or balances.')" />
            </p>
            <dl class="grid sm:grid-cols-2 gap-3 my-3">
                @foreach($capitalBalances as $code => $amount)<div><dt>{{ __('Net contributed capital') }} · {{ $code }}</dt><dd class="font-semibold">{{ display_money($amount) }}</dd></div>@endforeach
            </dl>
            
            @if(tenant_can('accounting.update-capital'))
            <form method="POST" action="{{ route('tenant.accounting.capital') }}" class="space-y-3 mt-3">
                @csrf @method('PUT')<input type="hidden" name="version" value="{{ $capital?->version ?? 0 }}">
                <x-ui.input name="name" :label="__('Name')" :value="old('name', $capital?->name ?? __('Capital'))" required maxlength="255" />
                <x-ui.button type="submit">{{ __('Save') }}</x-ui.button>
            </form>
            @endif
        </x-ui.card>
    </x-ui.record-panel>
    </x-ui.record-tabs>
</div>
@endsection
