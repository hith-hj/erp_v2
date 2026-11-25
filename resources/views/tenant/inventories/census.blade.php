@extends('layouts.tenant')
@section('heading', __('Stock census'))
@section('actions')
    <x-ui.button :href="route('tenant.inventories.index')" variant="secondary">{{ __('Inventories') }}</x-ui.button>
@endsection
@section('content')
<div class="space-y-4">
    <p class="text-sm text-slate-500">{{ __('Current quantities in material default units, including unassigned zero balances. No quantities are reserved separately.') }}</p>
    <form method="GET" class="flex flex-wrap items-end gap-3">
        <x-ui.input name="search" :label="__('Find materials')" :value="request('search')" />
        <x-ui.select name="inventory_id" :label="__('Inventory')" :options="$inventories" :value="request('inventory_id')" :placeholder="__('All inventories')" />
        <x-ui.select name="quantity" :label="__('Quantity')" :options="['all' => __('All'), 'nonzero' => __('Nonzero balances'), 'zero' => __('Zero balances')]" :value="request('quantity', 'all')" />
        <x-ui.select name="per_page" :label="__('Per page')" :options="[15 => 15, 25 => 25, 50 => 50, 100 => 100]" :value="request('per_page', 25)" />
        <x-ui.button type="submit">{{ __('Search') }}</x-ui.button>
        <x-ui.button :href="route('tenant.inventories.census')" variant="secondary">{{ __('Clear') }}</x-ui.button>
    </form>
    <x-ui.table>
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
