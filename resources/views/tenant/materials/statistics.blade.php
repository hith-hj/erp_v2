@extends('layouts.tenant')
@section('heading', __('Material statistics'))
@section('actions')
    <x-ui.help :text="__('Posted purchases and sales with dated returns. Amounts use original currencies and recorded rates; totals exclude document-level discounts and are not profit or stock balances.')" />
    @if($material && tenant_can('material-reports.export'))
        <x-ui.button variant="secondary" :href="route('tenant.material-statistics.export', request()->only('material_id', 'inventory_id', 'from', 'to', 'kind'))">{{ __('Export CSV') }}</x-ui.button>
        <x-ui.button variant="secondary" onclick="window.print()">{{ __('Print current page') }}</x-ui.button>
    @endif
@endsection
@section('content')
<div class="space-y-4">
    <form method="GET" class="grid items-end gap-3 sm:grid-cols-3">
        <x-ui.input name="search" :label="__('Search materials')" :value="request('search')" />
        <x-ui.select name="material_id" :label="__('Material')" :options="$materials" :value="request('material_id')" :placeholder="__('Select a material')" />
        <x-ui.select name="inventory_id" :label="__('Inventory')" :options="$inventories" :value="request('inventory_id')" :placeholder="__('All')" />
        <x-ui.input name="from" type="date" :label="__('From')" :value="request('from')" />
        <x-ui.input name="to" type="date" :label="__('To')" :value="request('to')" />
        <x-ui.select name="kind" :label="__('Type')" :options="['purchase' => __('Purchase'), 'sale' => __('Sale')]" :value="request('kind')" :placeholder="__('All')" />
        <x-ui.button type="submit">{{ __('Filter') }}</x-ui.button>
    </form>
    @if($material)
        <x-ui.card :title="$material->name">
            <div class="grid gap-4 sm:grid-cols-2">
                @forelse($summary as $currency => $totals)
                    <dl class="space-y-2"><dt class="font-semibold">{{ $currency }}</dt>
                        @foreach(['purchase' => 'Purchases', 'purchase-return' => 'Purchase returns', 'sale' => 'Sales', 'sale-return' => 'Sales returns'] as $key => $label)
                            <div class="flex justify-between gap-3"><dt>{{ __($label) }}</dt><dd class="tabular-nums">{{ display_money($totals[$key] ?? '0') }}</dd></div>
                        @endforeach
                    </dl>
                @empty
                    <p>{{ __('No matching records.') }}</p>
                @endforelse
            </div>
        </x-ui.card>
        <x-ui.table>
            <x-slot:head><tr>
                @foreach(['Date / type', 'Document', 'Inventory', 'Quantity', 'Normalized quantity', 'Unit price', 'Amount', 'Recorded rate'] as $label)
                    <x-ui.table.heading>{{ __($label) }}</x-ui.table.heading>
                @endforeach
            </tr></x-slot:head>
            @forelse($entries as $entry)
                <x-ui.table.row>
                    <x-ui.table.cell>{{ workspace_datetime($entry->occurred_at) }}<div>{{ __($entry->kind === 'purchase' ? ($entry->is_return ? 'Purchase returns' : 'Purchase') : ($entry->is_return ? 'Sales returns' : 'Sale')) }}</div></x-ui.table.cell>
                    <x-ui.table.cell>@can('documents.'.$entry->kind.'.view')<a class="text-primary" href="{{ route('tenant.documents.show', $entry->document_id) }}">{{ $entry->document_id }}</a>@else{{ $entry->document_id }}@endcan</x-ui.table.cell>
                    <x-ui.table.cell>{{ $entry->inventory_name }}</x-ui.table.cell>
                    <x-ui.table.cell>{{ display_decimal($entry->quantity) }} {{ $entry->unit_code }}</x-ui.table.cell>
                    <x-ui.table.cell>{{ display_decimal($entry->normalized_quantity) }} {{ $entry->base_unit_code }}</x-ui.table.cell>
                    <x-ui.table.cell>{{ display_money($entry->unit_price) }} {{ $entry->currency_code }}</x-ui.table.cell>
                    <x-ui.table.cell>{{ display_money($entry->amount) }} {{ $entry->currency_code }}</x-ui.table.cell>
                    <x-ui.table.cell>{{ display_decimal($entry->currency_rate) }}</x-ui.table.cell>
                </x-ui.table.row>
            @empty
                <x-ui.table.row><x-ui.table.cell colspan="8">{{ __('No matching records.') }}</x-ui.table.cell></x-ui.table.row>
            @endforelse
        </x-ui.table>
        {{ $entries->links() }}
    @else
        <x-ui.card><p>{{ __('Select a material to view its posted trade history.') }}</p></x-ui.card>
    @endif
</div>
@endsection
