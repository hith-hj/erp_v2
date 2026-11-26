@extends('layouts.tenant')
@section('heading', $material->name)
@section('subtitle', __('Material profile'))
@section('heading-meta')
    <x-ui.badge :tone="$material->is_active ? 'success' : 'neutral'">{{ $material->is_active ? __('Active') : __('Inactive') }}</x-ui.badge>
    <x-ui.badge tone="info">{{ $material->type === 'manufactured' ? __('Manufactured material') : __('Base material') }}</x-ui.badge>
@endsection
@section('crumbs')<li><a href="{{ route('tenant.materials.index') }}">{{ __('Materials') }}</a></li>@endsection
@section('actions')
    @if ($material->is_active && tenant_can('stock.receipt'))
        <x-ui.button size="sm" :href="route('tenant.stock.create', ['kind' => 'receipt', 'material_id' => $material->id])" icon="box-arrow-in-down">{{ __('Receive stock') }}</x-ui.button>
    @endif
    <x-ui.button :href="route('tenant.materials.index')" variant="secondary" icon="arrow-return-left">{{ __('Materials') }}</x-ui.button>
@endsection
@section('content')
    @php
        $allowedTabs = ['overview'];
        if (isset($balances)) $allowedTabs[] = 'distribution';
        if (isset($movements)) $allowedTabs[] = 'movements';
        foreach (['books' => 'material-books.view', 'costs' => 'accounting.view', 'edit' => 'materials.update', 'maintenance' => 'materials.delete'] as $key => $permission) {
            if (tenant_can($permission)) $allowedTabs[] = $key;
        }
        $requestedTab = $errors->any() ? old('_material_tab', 'edit') : request('tab', request('parent_search') !== null ? 'edit' : (request('cost_page') !== null ? 'costs' : 'overview'));
        $activeMaterialTab = in_array($requestedTab, $allowedTabs, true) ? $requestedTab : 'overview';
    @endphp
    <div class="space-y-4">
        @include('tenant.materials.tabs')
        @if ($activeMaterialTab === 'overview')
            <x-ui.card :title="__('Material details')">
                <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
                    <div><dt class="text-xs text-slate-500">{{ __('Name') }}</dt><dd class="mt-1 font-medium">{{ $material->name }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('Default unit') }}</dt><dd class="mt-1 font-medium">{{ $material->defaultUnitMapping?->defaultUnit?->name ?? __('Not configured') }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('Parent material') }}</dt><dd class="mt-1 font-medium">{{ $material->parent?->name ?? __('Independent material') }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('Created') }}</dt><dd class="mt-1">{{ workspace_datetime($material->created_at, 'Y-m-d') }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('Last updated') }}</dt><dd class="mt-1">{{ workspace_datetime($material->updated_at, 'Y-m-d H:i') }}</dd></div>
                    <div><dt class="text-xs text-slate-500">{{ __('Database') }}</dt><dd class="mt-1">{{ $operationalDatabase?->name ?? '—' }}</dd></div>
                    <div class="sm:col-span-2 lg:col-span-3"><dt class="text-xs text-slate-500">{{ __('Description') }}</dt><dd class="mt-1 whitespace-pre-wrap text-slate-600 dark:text-slate-300">{{ $material->description ?: __('No description added.') }}</dd></div>
                </dl>
            </x-ui.card>
        @elseif ($activeMaterialTab === 'books')
            @include('tenant.materials.books')
        @elseif ($activeMaterialTab === 'distribution')
            @include('tenant.materials.distribution')
        @elseif ($activeMaterialTab === 'movements')
            @include('tenant.materials.movements')
        @elseif ($activeMaterialTab === 'costs' && $materialCosts !== null)
            @include('tenant.materials.expense-allocations')
        @elseif ($activeMaterialTab === 'edit')
            <x-ui.card :title="__('Edit material')" class="max-w-3xl">
                @include('tenant.materials.parent-search')
                <form method="POST" action="{{ route('tenant.materials.update', $material->id) }}" class="space-y-5">
                    @csrf @method('PUT')<input type="hidden" name="_material_tab" value="edit"><input type="hidden" name="version" value="{{ $material->version }}">
                    <x-ui.input name="name" :label="__('Name')" :value="$material->name" required />
                    <x-ui.textarea name="description" :label="__('Description')" :value="$material->description" rows="4" />
                    @include('tenant.materials.metadata-fields')
                    <div class="flex justify-end border-t border-slate-200 pt-4 dark:border-slate-800"><x-ui.button type="submit" icon="check-lg">{{ __('Save changes') }}</x-ui.button></div>
                </form>
            </x-ui.card>
        @elseif ($activeMaterialTab === 'maintenance')
            <x-ui.card :title="__('Record maintenance')" class="max-w-3xl">
                <x-ui.help :text="__('Archiving is available only when the record has no protected dependencies or history.')" />
                <form method="POST" action="{{ route('tenant.materials.destroy', $material->id) }}" data-confirm="{{ __('Delete material :name?', ['name' => $material->name]) }}">@csrf @method('DELETE')<input type="hidden" name="_material_tab" value="maintenance"><input type="hidden" name="version" value="{{ $material->version }}"><x-ui.button type="submit" variant="outline-danger" icon="archive">{{ __('Archive material') }}</x-ui.button></form>
            </x-ui.card>
        @endif
    </div>
@endsection
