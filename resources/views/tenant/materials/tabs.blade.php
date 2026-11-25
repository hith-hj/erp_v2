@php
    $materialTabs = [
        ['label' => __('Material details'), 'icon' => 'box-seam', 'url' => route('tenant.materials.show', $material->id), 'active' => $activeMaterialTab === 'overview'],
    ];
    if (tenant_can('units.view') && tenant_can('materials.view')) {
        $materialTabs[] = ['label' => __('Unit conversions'), 'icon' => 'rulers', 'url' => route('tenant.materials.units', $material->id), 'active' => $activeMaterialTab === 'units'];
    }
    if (tenant_can('material-prices.view')) {
        $materialTabs[] = ['label' => __('Price cards'), 'icon' => 'tag', 'url' => route('tenant.materials.price-cards', $material->id), 'active' => $activeMaterialTab === 'price-cards'];
    }
    foreach ([
        'books' => ['material-books.view', 'Material books', 'journals'],
        'distribution' => ['inventories.view', 'Inventory distribution', 'boxes'],
        'movements' => ['stock.view', 'Stock movements', 'arrow-left-right'],
        'costs' => ['accounting.view', 'Material expense allocations', 'journal-bookmark'],
        'edit' => ['materials.update', 'Edit material', 'pencil'],
        'maintenance' => ['materials.delete', 'Record maintenance', 'gear'],
    ] as $key => [$permission, $label, $icon]) {
        if (tenant_can($permission)) {
            $materialTabs[] = ['label' => __($label), 'icon' => $icon, 'url' => route('tenant.materials.show', ['material' => $material->id, 'tab' => $key]), 'active' => $activeMaterialTab === $key];
        }
    }
@endphp
<x-ui.section-tabs :items="$materialTabs" />
