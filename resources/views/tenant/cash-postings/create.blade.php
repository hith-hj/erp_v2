@extends('layouts.tenant')
@section('heading', __(['deposit' => 'Cash deposit', 'withdrawal' => 'Cash withdrawal', 'transfer' => 'Cash transfer'][$kind]))
@section('subtitle', __('Record an amount and a clear reason. Your cash history stays traceable.'))
@section('crumbs')<li><a href="{{ $contextCashier ? route('tenant.cashiers.show', $contextCashier->id) : route('tenant.cashiers.index') }}">{{ $contextCashier?->name ?? __('Cashiers') }}</a></li>@endsection
@section('content')
    <div class="mx-auto max-w-7xl space-y-5">
        @if (! $contextCashier || $kind === 'transfer')
        <form method="GET" class="flex flex-wrap items-end gap-3 rounded-xl bg-white p-4 ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800">
            <input type="hidden" name="kind" value="{{ $kind }}">
            @if ($contextCashier)<input type="hidden" name="cashier_id" value="{{ $contextCashier->id }}">@endif
            @if (! $contextCashier)<div class="min-w-48 flex-1"><x-ui.input name="search" :label="__('Find cashiers')" :value="request('search')" :hint="__('Up to 100 matching cashiers are shown. Search before entering an amount.')" /></div>@endif
            @if ($kind === 'transfer')<div class="min-w-48 flex-1"><x-ui.input name="destination_search" :label="__('Find destination cashiers')" :value="request('destination_search')" /></div>@endif
            <x-ui.button type="submit" variant="secondary">{{ __('Search') }}</x-ui.button>
        </form>
        @endif
        <x-ui.card :title="__($kind === 'deposit' ? 'Cash deposit' : ($kind === 'withdrawal' ? 'Cash withdrawal' : 'Cash transfer'))" :subtitle="__('Amounts stay in the cashier currency. Transfers require matching currencies.')">
            @php
                $previewCashiers = $contextCashier ? collect([$contextCashier]) : $cashiers;
                $previewCurrencies = $previewCashiers->pluck('currency')->filter()->keyBy('id')->map(fn ($currency) => ['code' => $currency->code, 'rate' => '1']);
                $initialCashier = $contextCashier?->id ?? old('cashier_id', $selectedCashierId ?? $cashiers->first()?->id);
            @endphp
            <form method="POST" action="{{ route('tenant.cash-postings.store') }}" class="space-y-3" data-confirm="{{ __('Post this cash movement?') }}"
                  x-data="partnerCash({}, @js($previewCashiers->pluck('currency_id', 'id')), @js(['cashier' => $initialCashier, 'amount' => old('amount')]), @js($previewCurrencies), @js(tenant_can('cashiers.view') ? $previewCashiers->pluck('balance', 'id') : []), @js(\App\Support\MoneyDisplay::precision()), @js($kind === 'deposit' ? 'receipt' : 'payment'))">
                @csrf
                <input type="hidden" name="kind" value="{{ $kind }}">
                <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::ulid()) }}">
                @if ($contextCashier)
                    <input type="hidden" name="cashier_id" value="{{ $contextCashier->id }}">
                    <div class="flex items-center gap-3 rounded-xl bg-slate-50 p-4 dark:bg-slate-950"><span class="grid size-10 place-items-center rounded-xl bg-primary/10 text-accent"><x-ui.icon name="safe" /></span><div><p class="text-xs text-slate-500">{{ __('Cashier') }}</p><p class="mt-1 text-sm font-semibold">{{ $contextCashier->name }} <span class="ms-2 text-slate-400">{{ $contextCashier->currency?->code }}</span></p></div></div>
                @else
                    <x-ui.select name="cashier_id" :label="__('Cashier')" :value="$selectedCashierId" :options="$cashiers->mapWithKeys(fn ($cashier) => [$cashier->id => $cashier->name.' — '.$cashier->currency?->code])->all()" x-model="cashier" x-on:change="cashierChanged()" required />
                @endif
                @if ($kind === 'transfer')<x-ui.select name="destination_id" :label="__('Destination cashier')" :options="$destinations->mapWithKeys(fn ($cashier) => [$cashier->id => $cashier->name.' — '.$cashier->currency?->code])->all()" required />@endif
                <x-ui.input name="amount" :label="__('Amount')" x-model="amount" inputmode="decimal" maxlength="25" required :hint="__('Positive amount, up to eight decimal places. Insufficient funds are blocked.')" />
                <x-ui.input name="reason" :label="__('Reason / reference')" maxlength="500" required :hint="__('Use a traceable reason for opening balances, deposits and withdrawals.')" />
                <x-ui.settlement-preview :show-exchange="false" remaining-label="Cashier balance after operation" />
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800"><x-ui.button :href="$contextCashier ? route('tenant.cashiers.show', $contextCashier->id) : route('tenant.cashiers.index')" variant="secondary">{{ __('Cancel') }}</x-ui.button><x-ui.button type="submit" icon="check-lg">{{ __('Post cash movement') }}</x-ui.button></div>
            </form>
        </x-ui.card>
    </div>
@endsection
