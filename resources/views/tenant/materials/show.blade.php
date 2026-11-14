@extends('layouts.tenant')
@section('heading', $material->name)
@section('subtitle', __('Material profile'))
@section('crumbs')<li><a href="{{ route('tenant.materials.index') }}">{{ __('Materials') }}</a></li>@endsection
@section('actions')
    <x-ui.button :href="route('tenant.materials.index')" variant="secondary" icon="arrow-return-left">{{ __('Materials') }}</x-ui.button>
    @if (tenant_can('units.view') && tenant_can('materials.view'))<x-ui.button :href="route('tenant.materials.units', $material->id)" icon="rulers">{{ __('Unit conversions') }}</x-ui.button>@endif
@endsection
@section('content')
    <div class="space-y-6">
        <x-ui.resource-header :title="$material->name" :description="$material->description ?: __('No description added.')" icon="box-seam" :eyebrow="__('Material profile')">
            <x-ui.badge :tone="$material->is_active ? 'success' : 'neutral'">{{ $material->is_active ? __('Active') : __('Inactive') }}</x-ui.badge>
            <x-ui.badge tone="info">{{ $material->type === 'manufactured' ? __('Manufactured material') : __('Base material') }}</x-ui.badge>
        </x-ui.resource-header>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <x-ui.metric :label="__('Default unit')" :value="$material->defaultUnitMapping?->defaultUnit?->name ?? __('Not configured')" icon="rulers" :hint="$material->defaultUnitMapping?->defaultUnit?->code" />
            <x-ui.metric :label="__('Parent material')" :value="$material->parent?->name ?? __('Independent material')" icon="diagram-3" />
            <x-ui.metric :label="__('Created')" :value="$material->created_at?->format('Y-m-d') ?? '—'" icon="calendar3" />
            <x-ui.metric :label="__('Database')" :value="$operationalDatabase?->name ?? '—'" icon="database" />
        </div>
        @if ($costAccounts !== null)
            @include('tenant.materials.cost-accounts')
        @endif
        <div class="grid items-start gap-6 xl:grid-cols-3">
            <div class="space-y-6 xl:col-span-2">
                <x-ui.card :title="__('Material details')">
                    <dl class="grid gap-6 text-sm sm:grid-cols-2">
                        <div><dt class="text-xs text-slate-500">{{ __('Name') }}</dt><dd class="mt-2 font-medium">{{ $material->name }}</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('Last updated') }}</dt><dd class="mt-2 font-medium">{{ $material->updated_at?->format('Y-m-d H:i') }}</dd></div>
                        <div class="sm:col-span-2"><dt class="text-xs text-slate-500">{{ __('Description') }}</dt><dd class="mt-2 whitespace-pre-wrap leading-relaxed text-slate-600 dark:text-slate-300">{{ $material->description ?: __('No description added.') }}</dd></div>
                    </dl>
                </x-ui.card>
                @if (tenant_can('materials.update'))
                    <details id="edit-material" class="group overflow-hidden rounded-xl bg-white ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800" @if ($errors->any() || request('parent_search') !== null) open @endif>
                        <summary class="flex cursor-pointer items-center justify-between p-5 text-sm font-semibold"><span><x-ui.icon name="pencil-square" class="me-2 text-accent" />{{ __('Edit material') }}</span><x-ui.icon name="chevron-down" class="transition group-open:rotate-180" /></summary>
                        <div class="space-y-5 border-t border-slate-200 p-5 dark:border-slate-800">
                            @include('tenant.materials.parent-search')
                            <form method="POST" action="{{ route('tenant.materials.update', $material->id) }}" class="space-y-5">
                                @csrf @method('PUT')<input type="hidden" name="version" value="{{ $material->version }}">
                                <x-ui.input name="name" :label="__('Name')" :value="$material->name" required />
                                <x-ui.textarea name="description" :label="__('Description')" :value="$material->description" rows="4" />
                                @include('tenant.materials.metadata-fields')
                                <div class="flex justify-end border-t border-slate-200 pt-4 dark:border-slate-800"><x-ui.button type="submit" icon="check-lg">{{ __('Save changes') }}</x-ui.button></div>
                            </form>
                        </div>
                    </details>
                @endif
            </div>
            <div class="space-y-6">
                <x-ui.card :title="__('Quantity setup')">
                    <span class="mb-4 grid size-10 place-items-center rounded-xl bg-primary/10 text-accent"><x-ui.icon name="rulers" /></span>
                    <p class="text-sm leading-relaxed text-slate-500">{{ __('Configure a default unit and conversion factors before receiving this material into stock.') }}</p>
                    @if (tenant_can('units.view') && tenant_can('materials.view'))<div class="mt-4"><x-ui.button :href="route('tenant.materials.units', $material->id)" variant="secondary" icon="arrow-right">{{ __('Unit conversions') }}</x-ui.button></div>@endif
                </x-ui.card>
                @if (tenant_can('materials.delete'))
                    <x-ui.card :title="__('Record maintenance')">
                        <p class="mb-4 text-sm leading-relaxed text-slate-500">{{ __('Archiving is available only when the record has no protected dependencies or history.') }}</p>
                        <form method="POST" action="{{ route('tenant.materials.destroy', $material->id) }}" data-confirm="{{ __('Delete material :name?', ['name' => $material->name]) }}">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $material->version }}"><x-ui.button type="submit" variant="outline-danger" icon="archive">{{ __('Archive material') }}</x-ui.button></form>
                    </x-ui.card>
                @endif
            </div>
        </div>
    </div>
@endsection
