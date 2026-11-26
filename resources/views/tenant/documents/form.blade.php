@extends('layouts.tenant')
@section('heading', $record ? __('Edit draft') : __('New invoice draft'))
@section('content')
<div class="space-y-3">
<p class="text-sm text-slate-600 dark:text-slate-300">{{ __('Save your work as a draft, then open it to post the invoice. Stock and the partner balance stay as they are until posting.') }}</p>
<form method="POST" action="{{ $record ? route('tenant.documents.update', $record->id) : route('tenant.documents.store') }}" class="space-y-3" x-data="tradeLines(@js(array_values(old('lines', $lines))), @js($materialUnits), @js(['materials' => $materials, 'availability' => $availability, 'kind' => $kind, 'inventoryId' => $inventoryId, 'currencyId' => old('currency_id', $record?->currency_id ?? $currencies->keys()->first()), 'url' => $record ? route('tenant.documents.edit', $record->id) : route('tenant.documents.create')]), @js(\App\Support\MoneyDisplay::precision()), @js($priceCards))" x-on:submit="if (loading || availabilityError) $event.preventDefault()">
@csrf @if($record) @method('PUT') <input type="hidden" name="version" value="{{ $record->version }}"> @endif
<input type="hidden" name="request_key" value="{{ old('request_key', (string) Illuminate\Support\Str::ulid()) }}">
<section class="rounded-xl border border-slate-200 bg-white p-3 dark:border-slate-700 dark:bg-slate-900">
<h2 class="mb-2 font-semibold">{{ __('Document details') }}</h2>
<div class="grid grid-cols-2 md:grid-cols-6 gap-x-3 gap-y-2">
<x-ui.select name="kind" x-model="kind" :label="__('Type')" :options="collect($documentKinds)->mapWithKeys(fn ($kind) => [$kind => $kind === 'purchase' ? __('Purchase') : __('Sale')])->all()" :selected="$kind"/>
<div>
    <x-ui.select name="partner_id" :label="__('Partner')" :options="$partners" :selected="$record?->partner_id" required :hint="__('Purchases: Vendor (VENDOR). Sales: Customer (CUSTOMER). The partner must be active and may have both classifications.')"/>
    @if($partners->isEmpty())
        <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">{{ __('Add a partner before saving this draft.') }}
        @if(tenant_can('partners.create'))<a href="{{ route('tenant.partners.create') }}" class="text-accent underline">{{ __('Create partner') }}</a>@endif</p>
    @endif
</div>
<div>
    <x-ui.select name="inventory_id" x-model="inventoryId" :label="__('Inventory')" :options="$inventories" :selected="$inventoryId" required/>
    @if($inventories->isEmpty())
        <p class="mt-2 text-sm text-slate-600 dark:text-slate-300">{{ __('Add an active inventory before saving this draft.') }}
        @if(tenant_can('inventories.create'))<a href="{{ route('tenant.inventories.create') }}" class="text-accent underline">{{ __('New inventory') }}</a>@endif</p>
    @endif
</div>
<x-ui.select name="currency_id" x-model="currencyId" :label="__('Currency')" :options="$currencies" :selected="$record?->currency_id"/>
<div class="col-span-2 min-w-0 lg:col-span-1"><x-ui.input name="reference" :label="__('Reference')" :value="$record?->reference" :hint="__('Invoice number or your own reference (optional).')"/></div>
</div>
</section>
<x-ui.document-section :title="__('Additional details')" :description="__('Optional notes, marks and recorded discount.')"><div class="grid gap-4 md:grid-cols-2"><x-ui.input name="note" :label="__('Notes')" :value="$record?->note"/><x-ui.input name="mark" :label="__('Mark')" :value="$record?->mark"/><x-ui.input name="level" :label="__('Level')" :value="$record?->level"/><x-ui.input name="recorded_discount" :label="__('Recorded discount (informational)')" :value="$record?->recorded_discount"/></div></x-ui.document-section>
@include('tenant.documents.lines')
<div class="sticky bottom-1 z-20 flex flex-wrap items-center justify-between gap-x-3 gap-y-1.5 rounded-xl border border-slate-200 bg-white/95 p-2 shadow-lg backdrop-blur dark:border-slate-700 dark:bg-slate-900/95">
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
        <x-ui.button type="button" size="sm" variant="secondary" icon="plus-lg" x-on:click="add()" x-bind:disabled="rows.length >= 100">{{ __('Add line') }}</x-ui.button>
        <p class="text-sm">{{ __('Total') }} <output id="draft-total" dir="ltr" class="font-semibold tabular-nums" x-text="total"></output></p>
    </div>
    <div class="ms-auto flex flex-wrap items-center gap-1.5">
        <x-ui.button size="sm" variant="ghost" :href="$record ? route('tenant.documents.show', $record) : route('tenant.documents.index')">{{ __('Cancel') }}</x-ui.button>
        <x-ui.button type="submit" size="sm" :disabled="$partners->isEmpty() || $inventories->isEmpty()" x-bind:disabled="@js($partners->isEmpty() || $inventories->isEmpty()) || loading || availabilityError">{{ __('Save draft') }}</x-ui.button>
    </div>
</div></form></div>
@endsection
