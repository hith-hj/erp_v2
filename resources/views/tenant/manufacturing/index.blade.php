@extends('layouts.tenant')
@section('heading', __('Manufacturing'))
@section('actions')
    @if(tenant_can('manufacturing.create-recipe'))
        <x-ui.button size="sm" :variant="$tab === 'recipes' ? 'primary' : 'secondary'" icon="plus-lg" :href="route('tenant.manufacturing.recipes.create')">{{ __('New template') }}</x-ui.button>
    @endif
    @if(tenant_can('manufacturing.create'))
        <x-ui.button size="sm" :variant="$tab === 'runs' ? 'primary' : 'secondary'" :href="route('tenant.manufacturing.create')">{{ __('New production') }}</x-ui.button>
    @endif
    @if(tenant_can('manufacturing.export'))
        @if($tab === 'runs')<x-ui.button size="sm" variant="secondary" icon="download" :href="route('tenant.manufacturing.export', $filters)">{{ __('Export matching CSV') }}</x-ui.button>@endif
        <x-ui.button size="sm" variant="secondary" icon="printer" onclick="window.print()">{{ __('Print current page') }}</x-ui.button>
    @endif
@endsection

@section('content')
@php
    $isRuns = $tab === 'runs';
    $sectionLabel = $isRuns ? __('Production runs') : __('Recipes');
    $statuses = ['draft' => __('Draft'), 'posted' => __('Posted'), 'reversed' => __('Reversed')];
    $resetUrl = route('tenant.manufacturing.index', ['tab' => $tab]);
    $activeFilters = array_filter([
        'search' => filled($filters['search'] ?? null) ? __('Search').' · '.$filters['search'] : null,
        'status' => $statuses[$filters['status'] ?? ''] ?? null,
    ]);
@endphp
<x-ui.table stacked :label="$sectionLabel">
    <x-slot:toolbar>
        <div class="px-2 pt-2 print:hidden">
            <x-ui.section-tabs :items="[
                ['label' => __('Production runs'), 'icon' => 'gear', 'active' => $isRuns, 'url' => route('tenant.manufacturing.index', ['tab' => 'runs'])],
                ['label' => __('Recipes'), 'icon' => 'boxes', 'active' => !$isRuns, 'url' => route('tenant.manufacturing.index', ['tab' => 'recipes'])],
            ]" />
        </div>
        <p class="hidden px-3 py-2 text-sm font-semibold print:block">{{ $sectionLabel }}</p>
        <x-ui.table.toolbar embedded :active-filters="$activeFilters" :reset-url="$resetUrl" :search-limit="100"
            :search-label="$isRuns ? __('Search by reference or recipe') : __('Search by recipe or output material')">
            <input type="hidden" name="tab" value="{{ $tab }}">
            @if($isRuns)
                <x-slot:advanced>
                    <x-ui.select name="status" :label="__('Status')" :options="['' => __('All')] + $statuses" :selected="$filters['status'] ?? null" />
                </x-slot:advanced>
            @endif
        </x-ui.table.toolbar>
    </x-slot:toolbar>
    <x-slot:head>
        <tr role="row">
            @foreach($isRuns ? ['Reference', 'Recipe', 'Quantity', 'Total cost', 'Status'] : ['Recipe', 'Output material', 'Output per batch'] as $heading)
                <x-ui.table.heading>{{ __($heading) }}</x-ui.table.heading>
            @endforeach
        </tr>
    </x-slot:head>
    @forelse($records as $record)
        @if($isRuns)
            <x-ui.table.row>
                <x-ui.table.cell class="ui-table-title-with-status"><a class="font-semibold text-accent hover:underline" href="{{ route('tenant.manufacturing.show', $record->id) }}"><bdi>{{ $record->reference ?: $record->id }}</bdi></a></x-ui.table.cell>
                <x-ui.table.cell :mobile-label="__('Recipe')">{{ $record->recipe->name }}</x-ui.table.cell>
                <x-ui.table.cell numeric :mobile-label="__('Quantity')"><bdi>{{ display_decimal($record->quantity) }}</bdi></x-ui.table.cell>
                <x-ui.table.cell numeric :mobile-label="__('Total cost')"><bdi>{{ display_money($record->total_cost) }} {{ $record->currency_code }}</bdi></x-ui.table.cell>
                <x-ui.table.cell class="ui-table-status"><x-ui.badge :tone="$record->status === 'posted' ? 'success' : ($record->status === 'draft' ? 'warning' : 'neutral')">{{ $statuses[$record->status] ?? $record->status }}</x-ui.badge></x-ui.table.cell>
            </x-ui.table.row>
        @else
            <x-ui.table.row>
                <x-ui.table.cell mobile-wide><a class="font-semibold text-accent hover:underline" href="{{ route('tenant.manufacturing.recipes.show', $record->id) }}">{{ $record->name }}</a></x-ui.table.cell>
                <x-ui.table.cell :mobile-label="__('Output material')">{{ $record->material->name }}</x-ui.table.cell>
                <x-ui.table.cell numeric :mobile-label="__('Output per batch')"><bdi>{{ display_decimal($record->output_quantity) }} {{ $record->unit->name }}</bdi></x-ui.table.cell>
            </x-ui.table.row>
        @endif
    @empty
        <x-ui.table.row>
            <x-ui.table.cell :colspan="$isRuns ? 5 : 3" mobile-wide>
                <p class="py-3 text-center text-sm text-slate-600 dark:text-slate-300">
                    @if(count($activeFilters)) {{ __('No results match these filters.') }}
                        <a class="ms-1 text-accent underline" href="{{ $resetUrl }}">{{ __('Reset') }}</a>
                    @else {{ $isRuns ? __('No production yet. Create a recipe to get started.') : __('No recipes yet.') }}
                    @endif
                </p>
            </x-ui.table.cell>
        </x-ui.table.row>
    @endforelse
    <x-slot:footer><x-ui.table.pagination :paginator="$records" compact /></x-slot:footer>
</x-ui.table>
@endsection
