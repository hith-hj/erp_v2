@extends('layouts.tenant')
@section('heading', __('Accounting'))
@section('actions')
    @if(tenant_can('accounting.export'))<x-ui.button variant="secondary" :href="route('tenant.accounting.export', request()->only('from','to','expense_id','search'))">{{ __('Export CSV') }}</x-ui.button><x-ui.button variant="secondary" onclick="window.print()">{{ __('Print') }}</x-ui.button>@endif
@endsection
@section('content')
<div class="space-y-4">
    <x-ui.record-tabs :sections="['entries' => ['Entries', 'journal-text'], 'summary' => ['Summary', 'bar-chart'], 'capital' => ['Capital', 'bank']]">
    <div x-cloak x-show="active !== 'capital'">
    <form method="GET" class="ui-report-filters">
        <x-ui.input name="from" type="date" :label="__('From')" :value="request('from')" />
        <x-ui.input name="to" type="date" :label="__('To')" :value="request('to')" />
        <x-ui.select name="expense_id" :label="__('Expense category')" :options="$expenses" :value="request('expense_id')" :placeholder="__('All')" />
        <x-ui.input name="search" :label="__('Search')" :value="request('search')" />
        <x-ui.button type="submit">{{ __('Filter') }}</x-ui.button>
    </form>
    </div>
    <x-ui.record-panel name="entries">
        <div class="mb-2 flex flex-wrap gap-1.5">
            @foreach (['expense-payment', 'expense-receipt'] as $kind)
                @if (tenant_can('accounting.'.\App\Services\Accounting\AccountingRules::KINDS[$kind]) && tenant_can('cash-postings.'.($kind === 'expense-payment' ? 'withdrawal' : 'deposit')))
                    <x-ui.button :href="route('tenant.accounting.create', ['kind' => $kind])" variant="secondary">{{ __(\App\Services\Accounting\AccountingRules::LABELS[$kind]) }}</x-ui.button>
                @endif
            @endforeach
        </div>
        <x-ui.table>
            <x-slot:head><tr><x-ui.table.heading>{{ __('Date / type') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Account') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Amount') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Reason') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Actions') }}</x-ui.table.heading></tr></x-slot:head>
            @forelse($entries as $entry)
                <x-ui.table.row>
                    <x-ui.table.cell>{{ workspace_datetime($entry->created_at) }}<div class="text-xs">{{ __(\App\Services\Accounting\AccountingRules::LABELS[$entry->kind]) }}</div><div class="text-xs font-mono">{{ $entry->id }}</div></x-ui.table.cell>
                    <x-ui.table.cell>{{ $entry->expense?->name ?? $entry->capital?->name }}
                        @if($entry->capital_id)<div class="text-xs">{{ $entry->contributor_name ?? __('Unassigned contributor') }}</div>@endif
                        @if($entry->material)<div class="text-xs">{{ $entry->material->name }}</div>@endif
                        @if($entry->cashPosting)<div class="text-xs">{{ $entry->cashPosting->cashier->name }}</div>@endif
                    </x-ui.table.cell>
                    <x-ui.table.cell>{{ display_money($entry->amount) }} {{ $entry->currency_code }}</x-ui.table.cell>
                    <x-ui.table.cell>{{ $entry->reason }}@if($entry->reverses_id)<div class="text-xs">{{ __('Reverses') }} {{ $entry->reverses_id }}</div>@endif</x-ui.table.cell>
                    <x-ui.table.cell>
                        @if($entry->reversal)<x-ui.badge>{{ __('Reversed') }}</x-ui.badge>
                        @elseif($entry->kind !== 'reversal' && tenant_can('accounting.reverse') && (!$entry->cash_posting_id || tenant_can('cash-postings.reverse')))
                            <form method="POST" action="{{ route('tenant.accounting.reverse', $entry->id) }}" class="flex min-w-44 items-start gap-1.5" data-confirm="{{ __('Reverse this accounting entry?') }}">
                                @csrf<input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::ulid() }}">
                                <div class="min-w-0 flex-1">
                                    <x-ui.input name="reason" :id="'reverse-'.$entry->id" :aria-label="__('Reversal reason')" :placeholder="__('Reversal reason')" required maxlength="500" />
                                </div>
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
        <div class="space-y-4" x-data="{}">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-2">
                    <h2 class="text-lg font-semibold">{{ $capital?->name ?? __('Capital') }}</h2>
                    <x-ui.help :text="__('Capital totals come from contributions, withdrawals and reversals. The name does not change cash or balances.')" />
                </div>
                @if ($capital && (tenant_can('accounting.contribute') || tenant_can('accounting.withdraw')))
                    <x-ui.button type="button" icon="plus-lg" @click="$refs.capitalDialog.showModal()">{{ __('Add contributor') }}</x-ui.button>
                @endif
            </div>
            <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @forelse ($capitalBalances as $code => $amount)
                    <div class="rounded-lg border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                        <dt class="text-sm text-slate-500 dark:text-slate-400">{{ __('Net contributed capital') }} · {{ $code }}</dt>
                        <dd class="mt-2 text-xl font-semibold tabular-nums" dir="ltr">{{ display_money($amount) }}</dd>
                    </div>
                @empty
                    <p class="text-sm text-slate-500">{{ __('No capital contributions recorded.') }}</p>
                @endforelse
            </dl>
            <x-ui.table>
                <x-slot:head><tr><x-ui.table.heading>{{ __('Contributor') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Currency') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Net contributed capital') }}</x-ui.table.heading></tr></x-slot:head>
                @forelse ($capitalContributors as $contributor => $currencies)
                    @foreach ($currencies as $code => $amount)
                        <x-ui.table.row><x-ui.table.cell class="font-semibold">{{ $contributor }}</x-ui.table.cell><x-ui.table.cell>{{ $code }}</x-ui.table.cell><x-ui.table.cell><span dir="ltr" class="tabular-nums">{{ display_money($amount) }}</span></x-ui.table.cell></x-ui.table.row>
                    @endforeach
                @empty
                    <x-ui.table.row><x-ui.table.cell colspan="3">{{ __('No capital contributions recorded.') }}</x-ui.table.cell></x-ui.table.row>
                @endforelse
            </x-ui.table>
            @if ($capital && (tenant_can('accounting.contribute') || tenant_can('accounting.withdraw')))
                <dialog x-ref="capitalDialog" aria-labelledby="capital-dialog-title"
                    @click="if ($event.target === $el && ($event.clientX < $el.getBoundingClientRect().left || $event.clientX > $el.getBoundingClientRect().right || $event.clientY < $el.getBoundingClientRect().top || $event.clientY > $el.getBoundingClientRect().bottom)) $el.close()"
                    @if ($errors->any() && old('lines') !== null) x-init="$nextTick(() => $el.showModal())" @endif
                    class="m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-4xl overflow-y-auto rounded-xl border border-slate-200 bg-white p-4 text-slate-900 shadow-xl backdrop:bg-slate-950/60 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100 sm:p-6">
                    <div class="flex items-center justify-between gap-3 border-b border-slate-200 pb-3 dark:border-slate-700">
                        <h2 id="capital-dialog-title" class="text-lg font-semibold">{{ __('Add contributor') }}</h2>
                        <x-ui.button type="button" variant="ghost" @click="$refs.capitalDialog.close()">{{ __('Close') }}</x-ui.button>
                    </div>
                    @if ($errors->any() && old('lines') !== null)<ul role="alert" class="mt-3 list-inside list-disc text-sm text-red-600 dark:text-red-400">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
                    @include('tenant.accounting.capital-lines')
                </dialog>
            @endif
            @if (tenant_can('accounting.update-capital'))
                <details class="rounded-lg border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900" @if ($errors->has('name') || $errors->has('version')) open @endif>
                    <summary class="cursor-pointer p-3 text-sm font-medium">{{ __('Capital settings') }}</summary>
                    <form method="POST" action="{{ route('tenant.accounting.capital') }}" class="flex flex-wrap items-end gap-3 border-t border-slate-200 p-3 dark:border-slate-700">
                        @csrf @method('PUT')<input type="hidden" name="version" value="{{ $capital?->version ?? 0 }}">
                        <div class="min-w-0 flex-1"><x-ui.input name="name" :label="__('Name')" :value="old('name', $capital?->name ?? __('Capital'))" required maxlength="255" /></div>
                        <x-ui.button type="submit" variant="secondary">{{ __('Save') }}</x-ui.button>
                    </form>
                </details>
            @endif
        </div>
    </x-ui.record-panel>
    </x-ui.record-tabs>
</div>
@endsection
