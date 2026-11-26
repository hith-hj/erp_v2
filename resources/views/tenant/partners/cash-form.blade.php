@extends('layouts.tenant')
@section('heading')
{{  $kind === 'receipt' ? __('Receive from partner') : __('Pay partner') }}
<x-ui.help :text="__('Partner cash entries remain unallocated. They do not settle a trade document.')" />
@endsection
@section('content')
<div class="mx-auto max-w-7xl space-y-5">
    <form method="GET" class="flex items-end gap-3">
        <input type="hidden" name="kind" value="{{ $kind }}">
        <x-ui.input name="search" :label="__('Search partners')" :value="request('search')" />
        <x-ui.button type="submit" variant="secondary">{{ __('Search') }}</x-ui.button>
    </form>
    <x-ui.card :title="__('Partner cash ledger')">
        @php
            $cashierCurrencies = $cashiers->pluck('currency_id', 'id');
            $initial = [
                'partner' => old('partner_id', request('partner_id', $partners->keys()->first())),
                'role' => old('role', ''),
                'cashier' => old('cashier_id', request('cashier_id', $cashiers->first()?->id)),
                'currency' => old('currency_id', ''), 'rate' => old('rate', ''), 'amount' => old('amount', ''),
            ];
        @endphp
        <form method="POST" action="{{ route('tenant.partner-cash.store') }}" class="space-y-4"
              x-data="partnerCash(@js($partnerRoles), @js($cashierCurrencies), @js($initial), @js($currencyRates), @js(tenant_can('cashiers.view') ? $cashiers->pluck('balance', 'id') : []), @js(\App\Support\MoneyDisplay::precision()), @js($kind))">
            @csrf
            <p role="note" class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-100">{{ __('partner-cash.unallocated') }}</p>
            <input type="hidden" name="kind" value="{{ $kind }}">
            <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::ulid()) }}">
            <x-ui.select name="partner_id" :label="__('Partner')" :options="$partners" :value="$initial['partner']" x-model="partner" x-on:change="partnerChanged()" required />
            <div x-show="roles.length !== 1">
                <x-ui.select name="role" :label="__('partner-cash.role')" :options="['customer' => __('Customer'), 'vendor' => __('Vendor')]" :placeholder="__('partner-cash.choose_role')" :value="$initial['role']" x-model="role" x-bind:disabled="roles.length === 1" required />
            </div>
            <input type="hidden" name="role" x-bind:value="role" x-bind:disabled="roles.length !== 1" disabled>
            <p x-cloak x-show="roles.length === 1" class="text-sm text-slate-600 dark:text-slate-300">
                {{ __('partner-cash.role') }}: <span x-text="role === 'customer' ? @js(__('Customer')) : @js(__('Vendor'))"></span>
            </p>
            <x-ui.select name="cashier_id" :label="__('Cashier')" :options="$cashiers->mapWithKeys(fn ($c) => [$c->id => $c->name.' · '.$c->currency->code])" :value="$initial['cashier']" x-model="cashier" x-on:change="cashierChanged()" required />
            <x-ui.input name="amount" :label="__('Cash amount in cashier currency')" :value="old('amount')" x-model="amount" inputmode="decimal" required />
            <x-ui.select name="currency_id" :label="__('Partner balance currency')" :options="$currencies" :value="$initial['currency']" x-model="currency" x-on:change="currencyChanged()" required />
            <div x-cloak x-show="converting" class="flex items-center justify-center">
                <x-ui.input name="rate" :label="__('Partner currency units per cashier currency unit (optional override)')" :value="$initial['rate']" x-model="rate" x-bind:disabled="!converting" inputmode="decimal" />
                <x-ui.help  :text="__('Leave the rate blank to use current currency rates. The accepted rate is saved permanently.')" />
            </div>
            <x-ui.input name="reason" :label="__('Reason')" :value="old('reason')" maxlength="500" required />
            <x-ui.settlement-preview remaining-label="Cashier balance after operation" />
            <x-ui.button type="submit">{{ __('Save') }}</x-ui.button>
        </form>
    </x-ui.card>
</div>
@endsection
