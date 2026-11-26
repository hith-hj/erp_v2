<x-ui.table.toolbar embedded :page-size="true" :search-label="$searchLabel"
    :reset-url="route('tenant.inventories.show', ['inventory' => $inventory->id, 'tab' => $tab])">
    <input type="hidden" name="tab" value="{{ $tab }}">
    @if (request('material_id'))<input type="hidden" name="material_id" value="{{ request('material_id') }}">@endif
</x-ui.table.toolbar>
