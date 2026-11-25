@extends('layouts.tenant')
@section('heading', __('Customer request'))
@section('actions')
    <x-ui.button variant="secondary" :href="route('tenant.customer-orders.index')">{{ __('Customer requests') }}</x-ui.button>
@endsection

@section('content')
@php
    $pending = $record->status === 'submitted';
    $canPostSale = $pending && tenant_can('documents.sale.create') && tenant_can('documents.sale.save') && tenant_can('stock.withdrawal');
    $priceInputs = $lines->keys()->map(function ($index) {
        $price = old('lines.'.$index.'.unit_price');

        return is_string($price) ? $price : '';
    });
@endphp
<div class="mx-auto max-w-5xl space-y-5 pb-8"
     @if($pending)
         x-data="customerRequestReview(@js([
             'quantities' => $lines->pluck('quantity'),
             'prices' => $priceInputs,
             'currencyId' => old('currency_id', ''),
             'currencies' => $currencies,
             'availability' => $availability,
             'stockWarnings' => $stockWarnings,
             'refreshUrl' => route('tenant.customer-orders.availability', $record->id),
             'moneyPlaces' => \App\Support\MoneyDisplay::precision(),
         ]))"
     @endif>
    <section class="space-y-3 rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-900">
        <p class="break-all text-sm text-slate-600 dark:text-slate-300"><bdi>{{ $record->reference ?: $record->id }}</bdi></p>
        <dl class="grid gap-4 sm:grid-cols-3">
            <div><dt>{{ __('Customer') }}</dt><dd class="font-semibold">{{ $partner->name }}</dd></div>
            <div><dt>{{ __('Inventory') }}</dt><dd class="font-semibold">{{ $inventory->name }}</dd></div>
            <div><dt>{{ __('Status') }}</dt><dd class="font-semibold">{{ $pending ? __('Pending review') : __(ucfirst($record->status)) }}</dd></div>
        </dl>
        @if($record->note)<p class="whitespace-pre-wrap text-sm">{{ $record->note }}</p>@endif
        @if($record->rejection_reason)<p>{{ __('Rejection reason') }}: {{ $record->rejection_reason }}</p>@endif
        @if($record->trade_document_id && tenant_can('documents.sale.view'))
            <x-ui.button :href="route('tenant.documents.show', $record->trade_document_id)" icon="receipt">{{ __('Resulting sale invoice') }}</x-ui.button>
        @endif
    </section>

    <div class="flex flex-wrap items-center gap-3">
        <h2 class="font-semibold">{{ __('Requested materials') }}</h2>
        @if($pending)
            <x-ui.button type="button" variant="secondary" x-on:click="refresh()" x-bind:disabled="busy || alreadyReviewed">{{ __('Refresh available quantities') }}</x-ui.button>
            <p x-cloak x-show="busy" role="status" class="text-sm">{{ __('Checking available quantities…') }}</p>
            <p x-cloak x-show="error" role="alert" class="text-sm text-red-700 dark:text-red-300">{{ __('Unable to refresh quantities. Try again.') }}</p>
            <p x-cloak x-show="alreadyReviewed" role="status" class="text-sm">
                {{ __('This request has already been reviewed.') }}
                <a href="{{ route('tenant.customer-orders.show', $record) }}" class="text-accent underline">{{ __('Reload request') }}</a>
            </p>
        @endif
    </div>

    @if($canPostSale)
        <form method="POST" action="{{ route('tenant.customer-orders.review', $record->id) }}" class="space-y-4"
              data-confirm="{{ __('Accept this request and post the sale invoice? Stock will be withdrawn and the customer balance will be updated.') }}"
              x-on:submit="if (!canAccept) $event.preventDefault()">
            @csrf
            <input type="hidden" name="decision" value="accept">
            <p class="text-sm text-slate-600 dark:text-slate-300">{{ __('Acceptance posts a sale invoice and stock. It does not record a payment.') }}</p>
            <div class="max-w-sm">
                <x-ui.select name="currency_id" :label="__('Sale currency')" :options="$currencies" :placeholder="__('Choose a currency')" required
                             x-bind:value="currencyId" x-on:change="changeCurrency($event.target.value)" />
                <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ __('Changing the currency clears the entered prices.') }}</p>
            </div>
    @endif

    <x-ui.table>
        <x-slot:head>
            <tr>
                <x-ui.table.heading>{{ __('Material') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Requested quantity') }}</x-ui.table.heading>
                @if($pending)<x-ui.table.heading>{{ __('Available quantity (default unit)') }}</x-ui.table.heading>@endif
                @if($canPostSale)<x-ui.table.heading>{{ __('Unit price') }}</x-ui.table.heading>@endif
            </tr>
        </x-slot:head>
        @foreach($lines as $index => $line)
            <x-ui.table.row>
                <x-ui.table.cell>{{ $materials[$line->material_id] ?? $line->material_id }}</x-ui.table.cell>
                <x-ui.table.cell><bdi>{{ display_decimal($line->quantity) }} {{ $units[$line->unit_id] ?? '' }}</bdi></x-ui.table.cell>
                @if($pending)
                    <x-ui.table.cell>
                        <bdi class="tabular-nums"><span x-text="availability[@js($line->material_id)] ?? '0'">{{ $availability[$line->material_id] ?? '0' }}</span>
                            {{ $units[$defaultUnits[$line->material_id] ?? ''] ?? '' }}</bdi>
                        <p x-show="stockWarnings[@js($line->material_id)] === 'insufficient'" x-cloak class="mt-1 text-sm text-red-700 dark:text-red-300">{{ __('Insufficient stock for the requested quantity.') }}</p>
                        <p x-show="stockWarnings[@js($line->material_id)] === 'missing-unit'" x-cloak class="mt-1 text-sm text-red-700 dark:text-red-300">{{ __('A requested unit no longer has a conversion for this material.') }}</p>
                    </x-ui.table.cell>
                @endif
                @if($canPostSale)
                    <x-ui.table.cell>
                        <input type="hidden" name="lines[{{ $index }}][id]" value="{{ $line->id }}">
                        <x-ui.input :id="'request-price-'.$line->id" name="lines[{{ $index }}][unit_price]"
                                    :aria-label="__('Unit price for :material, line :line', ['material' => $materials[$line->material_id] ?? $line->material_id, 'line' => $loop->iteration])"
                                    :value="$priceInputs[$index]" :error="$errors->first('lines.'.$index.'.unit_price')"
                                    inputmode="decimal" dir="ltr" required x-model="prices[{{ $index }}]" />
                    </x-ui.table.cell>
                @endif
            </x-ui.table.row>
        @endforeach
    </x-ui.table>

    @if($canPostSale)
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-slate-50 p-4 dark:bg-slate-800">
                <div>
                    <p class="text-sm text-slate-600 dark:text-slate-300">{{ __('Request total') }}</p>
                    <output class="font-semibold tabular-nums" x-bind:dir="currencyCode && total !== null ? 'ltr' : null"
                            x-text="currencyCode && total !== null ? total + ' ' + currencyCode : @js(__('Choose a currency and enter a valid price for each line.'))"></output>
                    <p x-show="Object.keys(stockWarnings).length > 0" x-cloak role="status" class="mt-1 text-sm text-red-700 dark:text-red-300">{{ __('Resolve the stock warnings above before posting.') }}</p>
                </div>
                <x-ui.button type="submit" :disabled="true" x-bind:disabled="!canAccept">{{ __('Accept and post sale') }}</x-ui.button>
            </div>
        </form>
    @elseif($pending)
        <x-ui.alert type="warning">{{ __('Accepting requires sale creation, sale posting and stock withdrawal permissions.') }}</x-ui.alert>
    @endif

    @if($pending)
        <details class="rounded-xl border border-slate-200 p-4 dark:border-slate-700" @if(old('decision') === 'reject') open @endif>
            <summary class="cursor-pointer">{{ __('Reject request') }}</summary>
            <form method="POST" action="{{ route('tenant.customer-orders.review', $record->id) }}" class="mt-4 space-y-3">
                @csrf
                <input type="hidden" name="decision" value="reject">
                <x-ui.input name="reason" :label="__('Rejection reason')" required maxlength="500" />
                <x-ui.button type="submit" variant="secondary" x-bind:disabled="alreadyReviewed">{{ __('Reject request') }}</x-ui.button>
            </form>
        </details>
    @endif
</div>
@endsection
