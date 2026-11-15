@php
    $materialTabs = [
        ['label' => __('Material details'), 'icon' => 'box-seam', 'url' => route('tenant.materials.show', $material->id), 'active' => $activeMaterialTab === 'overview'],
    ];
    if (tenant_can('units.view') && tenant_can('materials.view')) {
        $materialTabs[] = ['label' => __('Unit conversions'), 'icon' => 'rulers', 'url' => route('tenant.materials.units', $material->id), 'active' => $activeMaterialTab === 'units'];
    }
    foreach (['costs' => ['accounts.view', 'Material cost accounts', 'journal-bookmark'], 'edit' => ['materials.update', 'Edit material', 'pencil'], 'maintenance' => ['materials.delete', 'Record maintenance', 'gear']] as $key => [$permission, $label, $icon]) {
        if (tenant_can($permission)) {
            $materialTabs[] = ['label' => __($label), 'icon' => $icon, 'url' => route('tenant.materials.show', ['material' => $material->id, 'tab' => $key]), 'active' => $activeMaterialTab === $key];
        }
    }
@endphp
<x-ui.section-tabs :items="$materialTabs" />
