@extends('layouts.tenant')
@section('heading', $kind === 'receipt' ? __('Receive from partner') : __('Pay partner'))
@section('content')
<div class="mx-auto max-w-3xl space-y-5">
    <x-ui.help :text="__('Partner cash entries remain unallocated. They do not settle a trade document.')" />
    <form method="GET" class="flex items-end gap-3">
        <input type="hidden" name="kind" value="{{ $kind }}">
        <x-ui.input name="search" :label="__('Search partners')" :value="request('search')" />
        <x-ui.button type="submit" variant="secondary">{{ __('Search') }}</x-ui.button>
    </form>
    <x-ui.card :title="__('Partner cash ledger')">
        <form method="POST" action="{{ route('tenant.partner-cash.store') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="kind" value="{{ $kind }}">
            <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::ulid()) }}">
            <x-ui.select name="partner_id" :label="__('Partner')" :options="$partners" :value="old('partner_id', request('partner_id'))" required />
            <x-ui.select name="role" :label="__('Partner role')" :options="['customer' => __('Customer'), 'vendor' => __('Vendor')]" :value="old('role')" required />
            <x-ui.select name="cashier_id" :label="__('Cashier')" :options="$cashiers->mapWithKeys(fn ($c) => [$c->id => $c->name.' · '.$c->currency->code])" :value="old('cashier_id', request('cashier_id'))" required />
            <x-ui.input name="amount" :label="__('Cash amount in cashier currency')" :value="old('amount')" inputmode="decimal" required />
            <x-ui.select name="currency_id" :label="__('Partner balance currency')" :options="$currencies" :value="old('currency_id')" required />
            <x-ui.input name="rate" :label="__('Partner currency units per cashier currency unit (optional override)')" :value="old('rate')" inputmode="decimal" />
            <x-ui.help :text="__('Leave the rate blank to use current currency rates. The accepted rate is saved permanently.')" />
            <x-ui.input name="reason" :label="__('Reason')" :value="old('reason')" maxlength="500" required />
            <x-ui.button type="submit">{{ __('Save') }}</x-ui.button>
        </form>
    </x-ui.card>
</div>
@endsection
