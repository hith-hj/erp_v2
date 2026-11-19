@extends('layouts.tenant')
@section('heading', __('Purchases and sales'))
@section('actions')
<div class="flex flex-wrap items-center gap-2">
@if(tenant_can('documents.create'))<x-ui.button :href="route('tenant.documents.create')">{{ __('New document') }}</x-ui.button>
@endif
@if(tenant_can('documents.export'))
<x-ui.button variant="secondary" :href="route('tenant.documents.export', request()->only(['kind', 'search']))">{{ __('Export CSV') }}</x-ui.button><x-ui.button variant="secondary" type="button" onclick="window.print()">{{ __('Print') }}</x-ui.button>
@endif
</div>
@endsection
@section('content')
<div class="mx-auto max-w-7xl space-y-5 pb-8">
<x-ui.resource-header :title="__('Purchases and sales')" icon="receipt" :description="__('Draft, save, settle and return trade documents.')" />

<form method="GET" class="grid items-end gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900 sm:grid-cols-[1fr_180px_auto]"><x-ui.input name="search" :label="__('Reference')" :value="request('search')"/><x-ui.select name="kind" :label="__('Type')" :options="['' => __('All')] + collect($documentKinds)->mapWithKeys(fn ($kind) => [$kind => $kind === 'purchase' ? __('Purchase') : __('Sale')])->all()" :selected="request('kind')"/><x-ui.button type="submit">{{ __('Search') }}</x-ui.button></form>
<x-ui.table><x-slot:head><tr><x-ui.table.heading>{{ __('Reference') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Type') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Status') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Total') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Outstanding') }}</x-ui.table.heading></tr></x-slot:head>
@forelse($records as $record)<x-ui.table.row><x-ui.table.cell><a class="font-medium text-primary hover:underline" href="{{ route('tenant.documents.show', $record->id) }}">{{ $record->reference ?: $record->id }}</a></x-ui.table.cell><x-ui.table.cell>{{ $record->kind === 'purchase' ? __('Purchase') : __('Sale') }}</x-ui.table.cell><x-ui.table.cell><span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium dark:bg-slate-800">{{ __(ucfirst($record->status)) }}</span></x-ui.table.cell><x-ui.table.cell>{{ display_decimal($record->total) }} {{ $record->currency_code }}</x-ui.table.cell><x-ui.table.cell>{{ display_decimal($record->outstanding ?? '—') }}</x-ui.table.cell></x-ui.table.row>
@empty<x-ui.table.row><x-ui.table.cell colspan="5">{{ __('No documents yet.') }}</x-ui.table.cell></x-ui.table.row>
@endforelse
</x-ui.table>{{ $records->links() }}</div>
@endsection
