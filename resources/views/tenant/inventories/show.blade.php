@extends('layouts.tenant')
@section('heading', $inventory->name)
@section('subtitle', __('Inventory workspace'))
@section('crumbs')<li><a href="{{ route('tenant.inventories.index') }}">{{ __('Inventories') }}</a></li>@endsection
@section('actions')
    @if(tenant_can('inventories.export') && tenant_can('inventories.view'))
        <x-ui.button variant="secondary" :href="route('tenant.inventories.export-balances', ['inventory' => $inventory->id, ...request()->only('search')])">{{ __('Export stock balances') }}</x-ui.button>
        <x-ui.button variant="secondary" onclick="window.print()">{{ __('Print current page') }}</x-ui.button>
    @endif
    <x-ui.button :href="route('tenant.inventories.index')" variant="secondary" icon="arrow-return-left">{{ __('Inventories') }}</x-ui.button>
    @if (tenant_can('inventories.update'))<x-ui.button :href="route('tenant.inventories.edit', $inventory->id)" variant="secondary" icon="pencil">{{ __('Edit inventory') }}</x-ui.button>@endif
@endsection
@section('content')
    <div class="space-y-6">
        <x-ui.resource-header :title="$inventory->name"  icon="buildings" :eyebrow="__('Inventory workspace')">
            <x-ui.badge :tone="$inventory->is_active ? 'success' : 'neutral'">{{ $inventory->is_active ? __('Active') : __('Inactive') }}</x-ui.badge>
            @if ($inventory->is_default)<x-ui.badge tone="info" icon="star-fill">{{ __('Default inventory') }}</x-ui.badge>@endif
            <x-slot:actions>
                @if ($inventory->is_active)
                    @foreach (['receipt' => ['Receive stock', 'box-arrow-in-down'], 'withdrawal' => ['Withdraw stock', 'box-arrow-up'], 'transfer' => ['Transfer stock', 'arrow-left-right']] as $kind => [$label, $icon])
                        @if (tenant_can('stock.'.$kind))<x-ui.button :href="route('tenant.stock.create', ['kind' => $kind, 'inventory_id' => $inventory->id])" :variant="$kind === 'receipt' ? 'primary' : 'secondary'" :icon="$icon">{{ __($label) }}</x-ui.button>@endif
                    @endforeach
                @endif
            </x-slot:actions>
        </x-ui.resource-header>
        @php
            $recordSections = ['details' => ['Record details', 'buildings']];
            if (tenant_can('inventories.view') && tenant_can('material-reports.view')) {
                $recordSections['statistics'] = ['Inventory statistics', 'bar-chart'];
                if ($tab !== 'statistics') $recordSections['statistics'][] = route('tenant.inventories.show', ['inventory' => $inventory->id, 'tab' => 'statistics', 'section' => 'statistics']);
            }
            foreach (['balances' => ['inventories.view', 'Stock balances', 'boxes'], 'movements' => ['stock.view', 'Stock movements', 'clock-history']] as $key => [$permission, $label, $icon]) {
                if (tenant_can($permission)) {
                    $recordSections[$key] = [$label, $icon];
                    if ($tab !== $key) $recordSections[$key][] = route('tenant.inventories.show', ['inventory' => $inventory->id, 'tab' => $key, 'section' => $key]);
                }
            }
            if (tenant_can('inventories.assign')) {
                $recordSections['assign'] = ['Assign material', 'plus-lg'];
                if ($tab !== 'balances') $recordSections['assign'][] = route('tenant.inventories.show', ['inventory' => $inventory->id, 'tab' => 'balances', 'section' => 'assign']);
            }
            if (tenant_can('inventories.set-default') || tenant_can('inventories.delete')) $recordSections['maintenance'] = ['Record maintenance', 'gear'];
        @endphp
        <x-ui.record-tabs :sections="$recordSections" :default="$tab">
            <x-ui.record-panel name="details">
                <x-ui.card :title="__('Record details')">
                    <dl class="grid gap-4 text-sm sm:grid-cols-3">
                        <div><dt class="text-xs text-slate-500">{{ __('Name') }}</dt><dd class="mt-1">{{ $inventory->name }}</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('Quantity basis') }}</dt><dd class="mt-1">{{ __('Material default unit') }}</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('Last updated') }}</dt><dd class="mt-1">{{ workspace_datetime($inventory->updated_at, 'Y-m-d H:i') }}</dd></div>
                    </dl>
                </x-ui.card>
            </x-ui.record-panel>
<x-ui.record-panel :name="$tab">
    @if ($tab === 'statistics')
        @include('tenant.inventories.statistics')
    @else
        <x-ui.table.toolbar :search-label="$tab === 'balances' ? __('Find materials') : __('Search movement reasons')" :reset-url="route('tenant.inventories.show', ['inventory' => $inventory->id, 'tab' => $tab])"><input type="hidden" name="tab" value="{{ $tab }}">@if (request('material_id'))<input type="hidden" name="material_id" value="{{ request('material_id') }}">@endif</x-ui.table.toolbar>
        @if ($tab === 'movements')
            @include('tenant.stock.history')
        @else
            <x-ui.table>
                <x-slot:head><tr><x-ui.table.heading>{{ __('Material') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Available quantity') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Default unit') }}</x-ui.table.heading><x-ui.table.heading align="end">{{ __('Actions') }}</x-ui.table.heading></tr></x-slot:head>
                @forelse ($balances as $balance)
                    <x-ui.table.row>
                        <x-ui.table.cell><div class="flex items-center gap-3"><span class="grid size-9 place-items-center rounded-lg bg-slate-100 text-slate-400 dark:bg-slate-800"><x-ui.icon name="box-seam" /></span><span class="font-semibold">{{ $balance->material?->name }}</span></div></x-ui.table.cell>
                        <x-ui.table.cell><span class="font-mono text-sm font-semibold tabular-nums" dir="ltr">{{ display_decimal($balance->quantity) }}</span></x-ui.table.cell>
                        <x-ui.table.cell><x-ui.badge tone="neutral">{{ $balance->material?->defaultUnitMapping?->defaultUnit?->code ?? '—' }}</x-ui.badge></x-ui.table.cell>
                        <x-ui.table.actions>
                            @if (tenant_can('stock.view'))<x-ui.table.action :href="route('tenant.inventories.show', ['inventory' => $inventory->id, 'tab' => 'movements', 'section' => 'movements', 'material_id' => $balance->material_id])" icon="clock-history">{{ __('History') }}</x-ui.table.action>@endif
                            @if (tenant_can('inventories.assign') && $balance->quantity === '0')<form method="POST" action="{{ route('tenant.inventories.unassign', [$inventory->id, $balance->material_id]) }}" data-confirm="{{ __('Remove this zero-stock assignment?') }}">@csrf @method('DELETE')<x-ui.button type="submit" variant="ghost" size="sm" icon="x-lg">{{ __('Remove') }}</x-ui.button></form>@endif
                        </x-ui.table.actions>
                    </x-ui.table.row>
                @empty
                    <x-ui.table.row><x-ui.table.cell colspan="4"><x-ui.empty-state icon="boxes" :title="__('No materials assigned.')" >{{ __('Assign a material or receive stock to get started.') }}</x-ui.empty-state></x-ui.table.cell></x-ui.table.row>
                @endforelse
            </x-ui.table>
            <x-ui.table.pagination :paginator="$balances" />
        @endif
    @endif
</x-ui.record-panel>
@if ($tab === 'balances' && tenant_can('inventories.assign'))
            <x-ui.record-panel name="assign">
                <x-ui.card :title="__('Assign material')" :subtitle="__('Add a material at zero quantity. Record quantities through Receive stock.')">
                    <form method="POST" action="{{ route('tenant.inventories.assign', $inventory->id) }}" class="flex flex-wrap items-end gap-3">@csrf<div class="min-w-48 flex-1"><x-ui.select name="material_id" :label="__('Material')" :options="$materials->pluck('name', 'id')" :placeholder="__('Select a material')" required /></div><x-ui.button type="submit" variant="secondary" icon="plus-lg">{{ __('Assign material') }}</x-ui.button></form>
                </x-ui.card>
            </x-ui.record-panel>
@endif
@if (isset($recordSections['maintenance']))
<x-ui.record-panel name="maintenance">
        @if (tenant_can('inventories.set-default') || tenant_can('inventories.delete'))
            <x-ui.card :title="__('Record maintenance')"><div class="flex flex-wrap gap-3">
                @if (tenant_can('inventories.set-default') && ! $inventory->is_default && $inventory->is_active)<form method="POST" action="{{ route('tenant.inventories.set-default', $inventory->id) }}">@csrf @method('PATCH')<input type="hidden" name="version" value="{{ $inventory->version }}"><x-ui.button type="submit" variant="secondary" icon="star">{{ __('Set default inventory') }}</x-ui.button></form>@endif
                @if (tenant_can('inventories.delete'))<form method="POST" action="{{ route('tenant.inventories.destroy', $inventory->id) }}" data-confirm="{{ __('Archive record :name?', ['name' => $inventory->name]) }}">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $inventory->version }}"><x-ui.button type="submit" variant="outline-danger" icon="archive">{{ __('Archive') }}</x-ui.button></form>@endif
            </div></x-ui.card>
        @endif

</x-ui.record-panel>
@endif
</x-ui.record-tabs>
    </div>
@endsection
