<x-ui.card :title="__('Inventory distribution')">
    @php($unit = $material->defaultUnitMapping?->defaultUnit?->code)
    <p class="mb-4 text-sm">
        {{ __('Total on hand') }} <strong class="ms-2 tabular-nums" dir="ltr">{{ $totalOnHand }} {{ $unit }}</strong>
    </p>
    <x-ui.table>
        <x-slot:head>
            <tr>
                <x-ui.table.heading>{{ __('Inventory') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Quantity') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Actions') }}</x-ui.table.heading>
            </tr>
        </x-slot:head>
        @forelse ($balances as $balance)
            <x-ui.table.row>
                <x-ui.table.cell>{{ $balance->inventory_name }}</x-ui.table.cell>
                <x-ui.table.cell><span class="tabular-nums" dir="ltr">{{ $balance->quantity }} {{ $unit }}</span></x-ui.table.cell>
                <x-ui.table.actions>
                    @if (tenant_can('inventories.browse') && tenant_can('stock.view'))
                        <x-ui.table.action :href="route('tenant.inventories.show', ['inventory' => $balance->inventory_id, 'tab' => 'movements', 'material_id' => $material->id])" icon="clock-history">{{ __('History') }}</x-ui.table.action>
                    @endif
                    @if ($material->is_active && $balance->inventory_active)
                        @include('tenant.stock.row-actions', ['inventoryId' => $balance->inventory_id, 'materialId' => $material->id])
                    @endif
                </x-ui.table.actions>
            </x-ui.table.row>
        @empty
            <x-ui.table.row>
                <x-ui.table.cell colspan="3"><x-ui.empty-state icon="boxes" :title="__('No inventory balances for this material.')" compact /></x-ui.table.cell>
            </x-ui.table.row>
        @endforelse
    </x-ui.table>
</x-ui.card>
