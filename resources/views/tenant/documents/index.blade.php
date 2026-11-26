@extends('layouts.tenant')
@section('heading', __('Purchases and sales'))
@section('actions')
    @if(tenant_can('documents.export'))
        <x-ui.button size="sm" variant="secondary" icon="download" :href="route('tenant.documents.export', $filters)">{{ __('Export matching CSV') }}</x-ui.button>
        <x-ui.button size="sm" variant="secondary" icon="printer" onclick="window.print()">{{ __('Print current page') }}</x-ui.button>
    @endif
    @if(tenant_can('documents.create'))
        <x-ui.button size="sm" icon="plus-lg" :href="route('tenant.documents.create')">{{ __('New invoice draft') }}</x-ui.button>
    @endif
@endsection

@section('content')
@php
    $kinds = collect($documentKinds)->mapWithKeys(fn ($kind) => [$kind => $kind === 'purchase' ? __('Purchase') : __('Sale')])->all();
    $sources = \App\Support\InvoiceSources::labels();
    $statuses = ['draft' => __('Draft'), 'saved' => __('Posted'), 'checked' => __('Checked'), 'audited' => __('Audited')];
    $activeFilters = array_filter([
        'search' => filled($filters['search'] ?? null) ? __('Reference').' · '.$filters['search'] : null,
        'kind' => $kinds[$filters['kind'] ?? ''] ?? null,
        'source' => $sources[$filters['source'] ?? ''] ?? null,
        'status' => $statuses[$filters['status'] ?? ''] ?? null,
        'partner' => filled($filters['partner'] ?? null) ? __('Partner').' · '.$filters['partner'] : null,
        'from' => isset($filters['from']) ? __('From').' · '.$filters['from'] : null,
        'to' => isset($filters['to']) ? __('To').' · '.$filters['to'] : null,
    ]);
@endphp
<x-ui.table stacked :label="__('Purchases and sales')">
    <x-slot:toolbar>
        <x-ui.table.toolbar embedded :active-filters="$activeFilters" :search-label="__('Search by reference')" :search-limit="100">
            <x-slot:advanced>
                <x-ui.select name="kind" :label="__('Type')" :options="['' => __('All')] + $kinds" :selected="$filters['kind'] ?? null" />
                <x-ui.select name="source" :label="__('Invoice source')" :options="['' => __('All')] + $sources" :selected="$filters['source'] ?? null" />
                <x-ui.select name="status" :label="__('Status')" :options="['' => __('All')] + $statuses" :selected="$filters['status'] ?? null" />
                <x-ui.input name="partner" :label="__('Partner name')" :value="$filters['partner'] ?? null" maxlength="100" />
                <x-ui.input type="date" name="from" :label="__('From')" :value="$filters['from'] ?? null" />
                <x-ui.input type="date" name="to" :label="__('To')" :value="$filters['to'] ?? null" />
            </x-slot:advanced>
        </x-ui.table.toolbar>
    </x-slot:toolbar>
    <x-slot:head>
        <tr role="row">
            @foreach(['Reference', 'Partner', 'Date', 'Type', 'Invoice source', 'Status', 'Total', 'Outstanding'] as $heading)
                <x-ui.table.heading>{{ __($heading) }}</x-ui.table.heading>
            @endforeach
        </tr>
    </x-slot:head>
    @forelse($records as $record)
        <x-ui.table.row>
            <x-ui.table.cell class="ui-table-title-with-status"><a class="font-semibold text-accent hover:underline" href="{{ route('tenant.documents.show', $record->id) }}"><bdi>{{ $record->reference ?: $record->id }}</bdi></a></x-ui.table.cell>
            <x-ui.table.cell :mobile-label="__('Partner')">{{ $record->partner?->name ?? '—' }}</x-ui.table.cell>
            <x-ui.table.cell :mobile-label="__('Date')"><bdi>{{ workspace_datetime($record->created_at, 'Y-m-d') }}</bdi></x-ui.table.cell>
            <x-ui.table.cell :mobile-label="__('Type')">{{ $kinds[$record->kind] ?? $record->kind }}</x-ui.table.cell>
            <x-ui.table.cell :mobile-label="__('Invoice source')">{{ $sources[$record->source] ?? __('Unknown source') }}</x-ui.table.cell>
            <x-ui.table.cell class="ui-table-status"><x-ui.badge :tone="$record->status === 'draft' ? 'warning' : 'success'">{{ $statuses[$record->status] ?? $record->status }}</x-ui.badge></x-ui.table.cell>
            <x-ui.table.cell numeric :mobile-label="__('Total')"><bdi>{{ display_money($record->total) }} {{ $record->currency_code }}</bdi></x-ui.table.cell>
            <x-ui.table.cell numeric :mobile-label="__('Outstanding')"><bdi>{{ display_money($record->outstanding ?? '—') }}</bdi></x-ui.table.cell>
        </x-ui.table.row>
    @empty
        <x-ui.table.row>
            <x-ui.table.cell colspan="8" mobile-wide>
                <p class="py-3 text-center text-sm text-slate-600 dark:text-slate-300">
                    @if(count($activeFilters)) {{ __('No results match these filters.') }}
                      <a class="ms-1 text-accent underline" href="{{ route('tenant.documents.index') }}">
                         {{ __('Reset') }}
                      </a>
                    @else {{ __('No documents yet.') }}
                    @endif
                </p>
            </x-ui.table.cell>
        </x-ui.table.row>
    @endforelse
    <x-slot:footer><x-ui.table.pagination :paginator="$records" compact /></x-slot:footer>
</x-ui.table>
@endsection
