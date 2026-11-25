@extends('layouts.tenant')
@section('heading', __('Trade document'))
@section('content')
<div class="mx-auto max-w-7xl space-y-5 pb-8">
{{--<details class="rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
<summary class="cursor-pointer text-sm font-medium">
{{ __('Find dropdown options') }}
<x-ui.help :text="__('Search by name before entering your document. Searching reloads this form.')" />
</summary>
<form method="GET" class="flex items-end gap-3"><x-ui.input name="search" :label="__('Search by name')" :value="request('search')"/><x-ui.button type="submit" x-bind:disabled="loading || availabilityError">{{ __('Search') }}</x-ui.button></form>
</details> --}}
<form method="POST" action="{{ $record ? route('tenant.documents.update', $record->id) : route('tenant.documents.store') }}" class="space-y-5" x-data="tradeLines(@js(array_values(old('lines', $lines))), @js($materialUnits), @js(['materials' => $materials, 'availability' => $availability, 'kind' => $kind, 'inventoryId' => $inventoryId, 'currencyId' => old('currency_id', $record?->currency_id ?? $currencies->keys()->first()), 'url' => $record ? route('tenant.documents.edit', $record->id) : route('tenant.documents.create')]), @js(\App\Support\MoneyDisplay::precision()), @js($priceCards))" x-on:submit="if (loading || availabilityError) $event.preventDefault()">
@csrf @if($record) @method('PUT') <input type="hidden" name="version" value="{{ $record->version }}"> @endif
<input type="hidden" name="request_key" value="{{ old('request_key', (string) Illuminate\Support\Str::ulid()) }}">
<section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900">
<h2 class="mb-4 font-semibold">{{ __('Document details') }}</h2>
<div class="grid gap-4 md:grid-cols-3 xl:grid-cols-3">
<x-ui.select name="kind" x-model="kind" :label="__('Type')" :options="collect($documentKinds)->mapWithKeys(fn ($kind) => [$kind => $kind === 'purchase' ? __('Purchase') : __('Sale')])->all()" :selected="$kind"/>
<x-ui.select name="partner_id" :label="__('Partner')" :options="$partners" :selected="$record?->partner_id" :hint="__('Purchases: Vendor (VENDOR). Sales: Customer (CUSTOMER). The partner must be active and may have both classifications.')"/>
<x-ui.select name="inventory_id" x-model="inventoryId" :label="__('Inventory')" :options="$inventories" :selected="$inventoryId"/>
<x-ui.select name="currency_id" x-model="currencyId" :label="__('Currency')" :options="$currencies" :selected="$record?->currency_id"/>
<x-ui.input name="reference" :label="__('Reference')" :value="$record?->reference" :hint="__('Invoice number or your own reference (optional).')"/>
</div>
</section>
<x-ui.document-section :title="__('Additional details')" :description="__('Optional notes, marks and recorded discount.')"><div class="grid gap-4 md:grid-cols-2"><x-ui.input name="note" :label="__('Notes')" :value="$record?->note"/><x-ui.input name="mark" :label="__('Mark')" :value="$record?->mark"/><x-ui.input name="level" :label="__('Level')" :value="$record?->level"/><x-ui.input name="recorded_discount" :label="__('Recorded discount (informational)')" :value="$record?->recorded_discount"/></div></x-ui.document-section>
@include('tenant.documents.lines')
<div class="absulote bottom-3 z-10 flex items-center justify-end gap-3 rounded-xl border border-slate-200 bg-white/95 p-3 shadow-lg backdrop-blur dark:border-slate-700 dark:bg-slate-900/95">
<x-ui.help :text="__('Drafts do not affect stock. Save the completed draft to post stock and create the bill.')" />
<x-ui.button type="submit">{{ __('Save draft') }}</x-ui.button>
<x-ui.button variant="secondary" :href="route('tenant.documents.index')">{{ __('Cancel') }}</x-ui.button>
</div></form></div>
@endsection
