@extends('layouts.tenant')

@section('heading', $material->name)

@section('subtitle')
    {{ __('In') }} <span class="font-mono">{{ $operationalDatabase?->name ?? __('no operational database') }}</span>
    Material created {{ $material->created_at?->toDateTimeString() }}
@endsection

@section('crumbs')
    <li><a href="{{ route('tenant.materials.index') }}">{{ __('Materials') }}</a></li>
@endsection

@section('content')
    @if (tenant_can('units.view'))
        <div class="mb-4"><x-ui.button :href="route('tenant.materials.units', $material->id)" variant="secondary" icon="rulers">{{ __('Unit conversions') }}</x-ui.button></div>
    @endif
    @php
        // Mirrors `can:materials.update` / `can:materials.delete` on the routes
        // backing these forms, so a read-only user is never shown an action that
        // would be denied on submit.
        $canUpdate = tenant_can('materials.update');
        $canDelete = tenant_can('materials.delete');
    @endphp

    <div class="mx-auto max-w-3xl space-y-5">
        <x-ui.card :title="__('Material details')">
            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                <div><dt class="text-xs text-slate-500">{{ __('Material type') }}</dt><dd class="mt-1 font-semibold">{{ $material->type === 'manufactured' ? __('Manufactured material') : __('Base material') }}</dd></div>
                <div><dt class="text-xs text-slate-500">{{ __('Status') }}</dt><dd class="mt-1"><x-ui.badge :tone="$material->is_active ? 'success' : 'neutral'">{{ $material->is_active ? __('Active') : __('Inactive') }}</x-ui.badge></dd></div>
                <div><dt class="text-xs text-slate-500">{{ __('Parent material') }}</dt><dd class="mt-1 font-semibold">{{ $material->parent?->name ?? '—' }}</dd></div>
                <div><dt class="text-xs text-slate-500">{{ __('Default unit') }}</dt><dd class="mt-1 font-semibold">{{ $material->defaultUnitMapping?->defaultUnit?->name ?? __('Not configured') }}</dd></div>
            </dl>
        </x-ui.card>
        @if ($canUpdate)
            @include('tenant.materials.parent-search')
            <x-ui.card :title="__('Edit material')" subtitle="Changes land in {{ $operationalDatabase?->name ?? 'the selected database' }}.">
                <form method="POST" action="{{ route('tenant.materials.update', $material) }}" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="version" value="{{ $material->version }}">

                    <x-ui.input name="name" :label="__('Name')" icon="box-seam"
                                :value="old('name', $material->name)" required />

                    <x-ui.textarea name="description" :label="__('Description')"
                                   :value="old('description', $material->description)" rows="4" />
                    @include('tenant.materials.metadata-fields')

                    <div class="flex gap-2 pt-2">
                        <x-ui.button type="submit" icon="check-lg">{{ __('Save') }}</x-ui.button>
                        <x-ui.button :href="route('tenant.materials.index')" variant="secondary">{{ __('Back') }}</x-ui.button>
                    </div>
                </form>
            </x-ui.card>
        @else
            {{-- Read-only: the user holds `materials.view` but not `materials.update`. --}}
            <x-ui.card :title="__('Material')">
                <dl class="space-y-4 text-sm">
                    <div>
                        <dt class="mb-1 font-medium">{{ __('Name') }}</dt>
                        <dd>{{ $material->name }}</dd>
                    </div>

                    <div>
                        <dt class="mb-1 font-medium">{{ __('Description') }}</dt>
                        <dd>{{ $material->description ?: '—' }}</dd>
                    </div>
                </dl>

                <div class="mt-6">
                    <x-ui.button :href="route('tenant.materials.index')" variant="secondary">{{ __('Back') }}</x-ui.button>
                </div>
            </x-ui.card>
        @endif

        @if ($canDelete)
            <form method="POST" action="{{ route('tenant.materials.destroy', $material) }}"
                  data-confirm="{{ __('Delete material :name?', ['name' => $material->name]) }}">
                <input type="hidden" name="version" value="{{ $material->version }}">
                @csrf
                @method('DELETE')

                <x-ui.button type="submit" variant="outline-danger" icon="trash">{{ __('Delete material') }}</x-ui.button>
            </form>
        @endif
    </div>
@endsection
