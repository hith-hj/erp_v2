@extends('layouts.tenant')
@section('heading', __('Inventories'))
@section('actions')
    @if (tenant_can('inventories.view'))<x-ui.button :href="route('tenant.inventories.census')" icon="table">{{ __('Stock census') }}</x-ui.button>@endif
    <x-ui.catalogue-export resource="inventories" />
    @if (tenant_can('inventories.create'))<x-ui.button :href="route('tenant.inventories.create')" icon="plus-lg">{{ __('New inventory') }}</x-ui.button>@endif
@endsection
@section('content')
    <div class="space-y-5">
        <x-ui.resource-header :title="__('Inventory locations')" :description="__('Open a location to manage its balances and stock movements.')" icon="buildings" :eyebrow="__('Operations')"><x-ui.badge tone="neutral">{{ number_format($inventories->total()) }} {{ __('Locations') }}</x-ui.badge></x-ui.resource-header>
        <x-ui.table.toolbar />
        <x-ui.table>
            <x-slot:head><tr>
                <x-ui.table.heading sort="name">{{ __('Name') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Status') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Default') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Actions') }}</x-ui.table.heading>
            </tr></x-slot:head>
            @forelse ($inventories as $inventory)
                <x-ui.table.row>
                    <x-ui.table.cell><a class="font-semibold hover:text-accent" href="{{ route('tenant.inventories.show', $inventory->id) }}"><span class="me-3 inline-grid size-9 place-items-center rounded-lg bg-primary/10 text-accent"><x-ui.icon name="buildings" /></span>{{ $inventory->name }}</a></x-ui.table.cell>
                    <x-ui.table.cell><x-ui.badge :tone="$inventory->is_active ? 'success' : 'neutral'">{{ $inventory->is_active ? __('Active') : __('Inactive') }}</x-ui.badge></x-ui.table.cell>
                    <x-ui.table.cell>@if ($inventory->is_default)<x-ui.badge tone="success" icon="star-fill">{{ __('Default') }}</x-ui.badge>@else<span class="text-slate-400">—</span>@endif</x-ui.table.cell>
                    <x-ui.table.actions>
                        <x-ui.table.action :href="route('tenant.inventories.show', $inventory->id)" icon="eye">{{ __('View') }}</x-ui.table.action>
                        @if (tenant_can('inventories.update'))<x-ui.table.action :href="route('tenant.inventories.edit', $inventory->id)" icon="pencil">{{ __('Edit') }}</x-ui.table.action>@endif
                    </x-ui.table.actions>
                </x-ui.table.row>
            @empty
                <x-ui.table.row><x-ui.table.cell colspan="4"><x-ui.empty-state icon="buildings" :title="__('No inventories yet.')" /></x-ui.table.cell></x-ui.table.row>
            @endforelse
        </x-ui.table>
        <x-ui.table.pagination :paginator="$inventories" />
    </div>
@endsection
