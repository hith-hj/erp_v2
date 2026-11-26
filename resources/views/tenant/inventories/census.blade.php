@extends('layouts.tenant')
@section('heading', __('Stock census'))
@section('subtitle', __('Current quantities in material default units, including unassigned zero balances. No quantities are reserved separately.'))
@section('actions')
    <x-ui.button :href="route('tenant.inventories.index')" variant="secondary">{{ __('Inventories') }}</x-ui.button>
@endsection
@section('content')
<div class="space-y-4">
    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.table.toolbar embedded :page-size="true" :search-label="__('Find materials')" :reset-url="route('tenant.inventories.census')"
                :active-filters="array_filter([$inventories[request('inventory_id')] ?? null, match (request('quantity')) { 'nonzero' => __('Nonzero balances'), 'zero' => __('Zero balances'), default => null }])">
                <div class="ui-toolbar-filter sm:max-w-64">
                    <label for="inventory_id" class="text-xs text-slate-600 dark:text-slate-400">{{ __('Inventory') }}</label>
                    <x-ui.select name="inventory_id" :options="$inventories" :value="request('inventory_id')" :placeholder="__('All inventories')" />
                </div>
                <div class="ui-toolbar-filter">
                    <label for="quantity" class="text-xs text-slate-600 dark:text-slate-400">{{ __('Quantity') }}</label>
                    <x-ui.select name="quantity" :options="['all' => __('All'), 'nonzero' => __('Nonzero balances'), 'zero' => __('Zero balances')]" :value="request('quantity', 'all')" />
                </div>
            </x-ui.table.toolbar>
        </x-slot:toolbar>
        <x-slot:head><tr>
            <x-ui.table.heading>{{ __('Material') }}</x-ui.table.heading>
            <x-ui.table.heading>{{ __('Inventory') }}</x-ui.table.heading>
            <x-ui.table.heading>{{ __('Available quantity') }}</x-ui.table.heading>
            <x-ui.table.heading>{{ __('Default unit') }}</x-ui.table.heading>
        </tr></x-slot:head>
        @forelse ($rows as $row)
            <x-ui.table.row>
                <x-ui.table.cell>{{ $row->material_name }}</x-ui.table.cell>
                <x-ui.table.cell>{{ $row->inventory_name }}</x-ui.table.cell>
                <x-ui.table.cell><span dir="ltr">{{ display_decimal($row->quantity) }}</span></x-ui.table.cell>
                <x-ui.table.cell>{{ $row->unit_code ?? '—' }}</x-ui.table.cell>
            </x-ui.table.row>
        @empty
            <x-ui.table.row><x-ui.table.cell colspan="4">{{ __('No records found.') }}</x-ui.table.cell></x-ui.table.row>
        @endforelse
    </x-ui.table>
    <x-ui.table.pagination :paginator="$rows" />
</div>
@endsection
