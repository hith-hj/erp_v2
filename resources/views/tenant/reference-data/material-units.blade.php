@extends('layouts.tenant')
@section('heading', $material->name)
@section('subtitle', __('Material profile'))
@section('actions')
    <x-ui.button :href="route('tenant.materials.index')" variant="secondary" icon="arrow-return-left">{{ __('Materials') }}</x-ui.button>
@endsection
@section('crumbs')
    <li><a href="{{ route('tenant.materials.show', $material->id) }}">{{ $material->name }}</a></li>
@endsection
@section('content')
    <div class="space-y-4">
        <x-ui.resource-header :title="$material->name">
            <x-ui.badge :tone="$material->is_active ? 'success' : 'neutral'">{{ $material->is_active ? __('Active') : __('Inactive') }}</x-ui.badge>
            <x-ui.badge tone="info">{{ $material->type === 'manufactured' ? __('Manufactured material') : __('Base material') }}</x-ui.badge>
        </x-ui.resource-header>
        @include('tenant.materials.tabs', ['activeMaterialTab' => 'units'])
        <x-ui.help :text="__('Quantities are normalized to the default unit for this material. Each conversion rate is the number of default units in one selected unit.')" />
        <x-ui.card :title="__('Unit conversions')" :subtitle="__('Existing conversions are preserved to protect stored quantities. Additional units may be added.')">
            <form method="POST" action="{{ route('tenant.materials.units.store', $material->id) }}" class="space-y-5">
                @csrf
                <input type="hidden" name="version" value="{{ $material->version }}">
                @php($defaultId = $mappings->firstWhere('default_slot', 1)?->unit_id)
                <x-ui.select name="default_unit_id" :label="__('Default unit')" :options="$units->pluck('name', 'id')" :value="$defaultId" :placeholder="__('Select a unit')" required :disabled="$defaultId !== null || ! tenant_can('units.update') || ! tenant_can('materials.update')" />
                @if ($defaultId)<input type="hidden" name="default_unit_id" value="{{ $defaultId }}">@endif
                @error('conversions')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
                @foreach ($mappings->whereNull('default_slot')->values() as $index => $mapping)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-800">
                        <span class="font-medium">{{ $units->firstWhere('id', $mapping->unit_id)?->name }}</span>
                        <span dir="ltr" class="font-mono">1 = {{ display_decimal($mapping->rate_to_default) }} {{ $units->firstWhere('id', $defaultId)?->code }}</span>
                        <input type="hidden" name="conversions[{{ $index }}][unit_id]" value="{{ $mapping->unit_id }}">
                        <input type="hidden" name="conversions[{{ $index }}][rate_to_default]" value="{{ $mapping->rate_to_default }}">
                    </div>
                @endforeach
                @if (tenant_can('units.update') && tenant_can('materials.update'))
                    <h3 class="text-sm font-semibold">{{ __('Add conversion units') }}</h3>
                    @php($offset = $mappings->whereNull('default_slot')->count())
                    @for ($row = $offset; $row < max($offset + 3, count(old('conversions', []))); $row++)
                        <div class="grid gap-4 rounded-xl border border-slate-200 p-4 dark:border-slate-800 sm:grid-cols-2">
                            <x-ui.select :name="'conversions['.$row.'][unit_id]'" :id="'conversion-unit-'.$row" :label="__('Unit')" :options="$units->whereNotIn('id', $mappings->pluck('unit_id'))->pluck('name', 'id')" :placeholder="__('Select a unit')" :value="old('conversions.'.$row.'.unit_id')" :error="$errors->first('conversions.'.$row.'.unit_id')" />
                            <x-ui.input :name="'conversions['.$row.'][rate_to_default]'" :id="'conversion-rate-'.$row" :label="__('Rate to default unit')" inputmode="decimal" :value="old('conversions.'.$row.'.rate_to_default')" :error="$errors->first('conversions.'.$row.'.rate_to_default')" />
                        </div>
                    @endfor
                    <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                        <x-ui.button :href="route('tenant.materials.show', $material->id)" variant="secondary">{{ __('Back') }}</x-ui.button>
                        <x-ui.button type="submit" icon="check-lg">{{ __('Save conversions') }}</x-ui.button>
                    </div>
                @endif
            </form>
        </x-ui.card>
    </div>
@endsection
