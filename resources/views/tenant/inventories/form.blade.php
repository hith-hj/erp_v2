@extends('layouts.tenant')
@section('heading', $inventory ? __('Edit inventory') : __('New inventory'))
@section('crumbs')<li><a href="{{ route('tenant.inventories.index') }}">{{ __('Inventories') }}</a></li>@endsection
@section('content')
    <div class="mx-auto mb-6 max-w-3xl"><x-ui.resource-header :title="$inventory ? __('Edit inventory') : __('New inventory')" :description="__('Give this location a clear name. Stock quantities are managed from its workspace.')" icon="buildings" :eyebrow="__('Inventories')" /></div>
    <x-ui.card class="mx-auto max-w-3xl" :title="__('Inventory details')" :subtitle="__('Quantities are managed through stock movements, never by editing this form.')">
        <form method="POST" action="{{ $inventory ? route('tenant.inventories.update', $inventory->id) : route('tenant.inventories.store') }}" class="space-y-5">
            @csrf
            @if ($inventory) @method('PUT') <input type="hidden" name="version" value="{{ $inventory->version }}"> @endif
            <div class="grid gap-5 sm:grid-cols-2">
                <x-ui.input name="name" :label="__('Name')" :value="$inventory?->name" maxlength="255" required />
                <x-ui.select name="is_active" :label="__('Status')" :value="$inventory ? (int) $inventory->is_active : 1" :options="[1 => __('Active'), 0 => __('Inactive')]" />
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                <x-ui.button :href="route('tenant.inventories.index')" variant="secondary">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button type="submit" icon="check-lg">{{ __('Save') }}</x-ui.button>
            </div>
        </form>
    </x-ui.card>
@endsection
