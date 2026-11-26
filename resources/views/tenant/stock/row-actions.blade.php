@foreach (['receipt' => ['Receive stock', 'box-arrow-in-down'], 'withdrawal' => ['Withdraw stock', 'box-arrow-up'], 'transfer' => ['Transfer stock', 'arrow-left-right']] as $kind => [$label, $icon])
    @if (tenant_can('stock.'.$kind))
        <x-ui.table.action :href="route('tenant.stock.create', ['kind' => $kind, 'inventory_id' => $inventoryId, 'material_id' => $materialId])" :icon="$icon">{{ __($label) }}</x-ui.table.action>
    @endif
@endforeach
