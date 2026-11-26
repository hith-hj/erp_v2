@extends('layouts.tenant')
@section('heading', __(['receipt' => 'Receive stock', 'withdrawal' => 'Withdraw stock', 'transfer' => 'Transfer stock'][$kind]))
@section('subtitle', __('Choose a material, then enter the quantity and unit. Stock is normalized automatically.'))
@section('crumbs')<li><a href="{{ $contextInventory ? route('tenant.inventories.show', ['inventory' => $contextInventory->id, 'tab' => 'movements']) : route('tenant.inventories.index') }}">{{ $contextInventory?->name ?? __('Inventories') }}</a></li>@endsection
@section('content')
    <div class="mx-auto max-w-5xl space-y-5">
        <x-ui.card :title="__('Choose a material')" :subtitle="__('Search the catalogue, then prepare the form. Up to 50 matching materials are shown.')">
            <form method="GET" class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-2 lg:grid-cols-[minmax(0,1fr)_auto_minmax(0,1fr)_auto]">
                <input type="hidden" name="kind" value="{{ $kind }}">
                @if (request('inventory_id'))<input type="hidden" name="inventory_id" value="{{ request('inventory_id') }}">@endif
                <x-ui.input type="search" name="search" :aria-label="__('Search')" :placeholder="__('Search')" :value="request('search')" />
                <x-ui.button type="submit" variant="secondary">{{ __('Search') }}</x-ui.button>
                <x-ui.select name="material_id" :aria-label="__('Material')" :options="$materials->pluck('name', 'id')" :value="$selectedMaterial?->id" :placeholder="__('Select a material')" />
                <x-ui.button type="submit">{{ __('Prepare movement') }}</x-ui.button>
            </form>
        </x-ui.card>
        @if ($selectedMaterial)
            <x-ui.card :title="$selectedMaterial->name" :subtitle="__('Only units configured for this material can be used.')">
                @if ($units->isEmpty())
                    <x-ui.empty-state icon="rulers" :title="__('Configure material units before posting stock.')">
                        <x-slot:action>
                            @if (tenant_can('units.view') && tenant_can('materials.view'))
                                <x-ui.button :href="route('tenant.materials.units', $selectedMaterial->id)">{{ __('Unit conversions') }}</x-ui.button>
                            @endif
                        </x-slot:action>
                    </x-ui.empty-state>
                @else
                    @php($initialInventory = $contextInventory?->id ?? old('inventory_id', $inventories->firstWhere('default_slot', 1)?->id))
                    <form method="POST" action="{{ route('tenant.stock.store') }}" class="space-y-3" data-confirm="{{ __('Post this stock movement?') }}"
                          x-data="{ inventory: @js($initialInventory), balances: @js($available) }">
                        @csrf
                        <input type="hidden" name="kind" value="{{ $kind }}">
                        <input type="hidden" name="material_id" value="{{ $selectedMaterial->id }}">
                        <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::ulid()) }}">
                        <div class="grid gap-5 sm:grid-cols-2">
                            @if ($contextInventory)
                                <input type="hidden" name="inventory_id" value="{{ $contextInventory->id }}">
                                <div class="rounded-xl bg-slate-50 p-4 text-sm dark:bg-slate-950"><p class="text-xs text-slate-500">{{ __('Inventory') }}</p><p class="mt-2 font-semibold"><x-ui.icon name="buildings" class="me-2 text-accent" />{{ $contextInventory->name }}</p></div>
                            @else
                                <x-ui.select name="inventory_id" :label="$kind === 'transfer' ? __('Source inventory') : __('Inventory')" :options="$inventories->pluck('name', 'id')" :value="$initialInventory" :placeholder="__('Select an inventory')" x-model="inventory" required />
                            @endif
                            @if ($kind === 'transfer')<x-ui.select name="destination_id" :label="__('Destination inventory')" :options="$inventories->pluck('name', 'id')" :placeholder="__('Select an inventory')" required />@endif
                            <x-ui.input name="quantity" :label="__('Entered quantity')" inputmode="decimal" required />
                            <x-ui.select name="unit_id" :label="__('Unit')" :options="$units->mapWithKeys(fn ($unit) => [$unit->id => $unit->name.' ('.$unit->code.')'])" :placeholder="__('Select a unit')" required />
                        </div>
                        @if ($defaultUnit)
                            <p class="text-sm text-slate-600 dark:text-slate-300" x-show="inventory" aria-live="polite">{{ __('Available quantity') }}
                                <bdi class="font-semibold" x-text="balances[inventory] ?? '0'">{{ $available[$initialInventory] ?? '0' }}</bdi> <bdi>{{ $defaultUnit }}</bdi>
                            </p>
                        @endif
                        <x-ui.textarea name="reason" :label="__('Reason / reference')" maxlength="500" required />
                        @error('request_key')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                        <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                            <x-ui.button :href="$contextInventory ? route('tenant.inventories.show', ['inventory' => $contextInventory->id, 'tab' => 'movements']) : route('tenant.inventories.index')" variant="secondary">{{ __('Cancel') }}</x-ui.button>
                            <x-ui.button type="submit" icon="check-lg">{{ __('Post movement') }}</x-ui.button>
                        </div>
                    </form>
                @endif
            </x-ui.card>
        @endif
    </div>
@endsection
