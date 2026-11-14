@extends('layouts.tenant')
@section('heading', $inventory->name)
@section('crumbs')<li><a href="{{ route('tenant.inventories.index') }}">{{ __('Inventories') }}</a></li>@endsection
@section('actions')
    @if (tenant_can('stock.view'))<x-ui.button :href="route('tenant.stock.index', ['inventory_id' => $inventory->id])" variant="secondary" icon="clock-history">{{ __('Stock movements') }}</x-ui.button>@endif
    @if (tenant_can('inventories.update'))<x-ui.button :href="route('tenant.inventories.edit', $inventory->id)" icon="pencil">{{ __('Edit') }}</x-ui.button>@endif
@endsection
@section('content')
    <div class="space-y-5">
        <x-ui.card :title="__('Inventory stock')" :subtitle="__('All balances are expressed in each material’s default unit.')">
            <div class="flex flex-wrap items-center gap-3">
                <x-ui.badge :tone="$inventory->is_active ? 'success' : 'neutral'">{{ $inventory->is_active ? __('Active') : __('Inactive') }}</x-ui.badge>
                @if ($inventory->is_default)<x-ui.badge tone="primary" icon="star-fill">{{ __('Default') }}</x-ui.badge>@endif
                @foreach (['receipt' => 'Receive stock', 'withdrawal' => 'Withdraw stock', 'transfer' => 'Transfer stock'] as $kind => $label)
                    @if (tenant_can('stock.'.$kind))<x-ui.button :href="route('tenant.stock.create', ['kind' => $kind, 'inventory_id' => $inventory->id])" variant="secondary" size="sm">{{ __($label) }}</x-ui.button>@endif
                @endforeach
            </div>
        </x-ui.card>
        <x-ui.table.toolbar />
        <x-ui.table>
            <x-slot:head><tr><x-ui.table.heading>{{ __('Material') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Quantity') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Default unit') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Actions') }}</x-ui.table.heading></tr></x-slot:head>
            @forelse ($balances as $balance)
                <x-ui.table.row>
                    <x-ui.table.cell class="font-semibold">{{ $balance->material?->name }}</x-ui.table.cell>
                    <x-ui.table.cell><span class="font-mono tabular-nums" dir="ltr">{{ $balance->quantity }}</span></x-ui.table.cell>
                    <x-ui.table.cell>{{ $balance->material?->defaultUnitMapping?->defaultUnit?->code ?? '—' }}</x-ui.table.cell>
                    <x-ui.table.actions>
                        @if (tenant_can('inventories.assign') && $balance->quantity === '0')
                            <form method="POST" action="{{ route('tenant.inventories.unassign', [$inventory->id, $balance->material_id]) }}" data-confirm="{{ __('Remove this zero-stock assignment?') }}">
                                @csrf @method('DELETE')
                                <x-ui.button type="submit" variant="outline-danger" size="sm">{{ __('Remove') }}</x-ui.button>
                            </form>
                        @endif
                    </x-ui.table.actions>
                </x-ui.table.row>
            @empty
                <x-ui.table.row><x-ui.table.cell colspan="4"><x-ui.empty-state icon="box-seam" :title="__('No materials assigned.')" /></x-ui.table.cell></x-ui.table.row>
            @endforelse
        </x-ui.table>
        <x-ui.table.pagination :paginator="$balances" />
        @if (tenant_can('inventories.assign'))
            <x-ui.card :title="__('Assign material')" :subtitle="__('Assigning a material starts at zero. Use a receipt to record an opening quantity. Search above to find more materials; up to 50 are shown.')">
                <form method="POST" action="{{ route('tenant.inventories.assign', $inventory->id) }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    <div class="min-w-48 flex-1"><x-ui.select name="material_id" :label="__('Material')" :options="$materials->pluck('name', 'id')" :placeholder="__('Select a material')" required /></div>
                    <x-ui.button type="submit">{{ __('Assign material') }}</x-ui.button>
                </form>
            </x-ui.card>
        @endif
        <div class="flex flex-wrap gap-3">
            @if (tenant_can('inventories.set-default') && ! $inventory->is_default && $inventory->is_active)
                <form method="POST" action="{{ route('tenant.inventories.set-default', $inventory->id) }}">@csrf @method('PATCH')<input type="hidden" name="version" value="{{ $inventory->version }}"><x-ui.button type="submit" variant="secondary" icon="star">{{ __('Set default inventory') }}</x-ui.button></form>
            @endif
            @if (tenant_can('inventories.delete'))
                <form method="POST" action="{{ route('tenant.inventories.destroy', $inventory->id) }}" data-confirm="{{ __('Archive record :name?', ['name' => $inventory->name]) }}">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $inventory->version }}"><x-ui.button type="submit" variant="outline-danger">{{ __('Archive') }}</x-ui.button></form>
            @endif
        </div>
    </div>
@endsection
