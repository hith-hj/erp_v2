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

    <div class="max-w-lg space-y-4">
        @if ($canUpdate)
            <x-ui.card :title="__('Edit material')" subtitle="Changes land in {{ $operationalDatabase?->name ?? 'the selected database' }}.">
                <form method="POST" action="{{ route('tenant.materials.update', $material) }}" class="space-y-4">
                    @csrf
                    @method('PUT')

                    <x-ui.input name="name" :label="__('Name')" icon="box-seam"
                                :value="old('name', $material->name)" required />

                    <x-ui.textarea name="description" :label="__('Description')"
                                   :value="old('description', $material->description)" rows="4" />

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
                @csrf
                @method('DELETE')

                <x-ui.button type="submit" variant="outline-danger" icon="trash">{{ __('Delete material') }}</x-ui.button>
            </form>
        @endif
    </div>
@endsection
