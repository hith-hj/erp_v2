@extends('layouts.tenant')

@section('heading', __('New material'))

@section('subtitle')
    {{ __('Created in') }} <span class="font-mono">{{ $operationalDatabase?->name ?? __('no operational database') }}</span>.
@endsection

@section('crumbs')
    <li><a href="{{ route('tenant.materials.index') }}">{{ __('Materials') }}</a></li>
@endsection

@section('content')
    @php($returnToMaterials = request('view') === 'tree' ? ['view' => 'tree', 'branch' => $selectedParent?->id] : [])
    <div class="mx-auto mb-6 max-w-7xl"><x-ui.resource-header :title="__('New material')" :description="__('Add the material details, then configure how quantities are measured.')" icon="box-seam" :eyebrow="__('Materials')" /></div>
    <div class="mx-auto max-w-7xl">@include('tenant.materials.parent-search')</div>
    <x-ui.card class="mx-auto max-w-7xl" :title="__('Material details')" :subtitle="__('Create the material, then configure its default unit and conversion factors before receiving stock.')">
        <form method="POST" action="{{ route('tenant.materials.store') }}" class="space-y-4">
            @csrf
            @if ($returnToMaterials)
                <input type="hidden" name="view" value="tree">
            @endif

            <x-ui.input name="name" :label="__('Name')" icon="box-seam" :value="old('name')" required />

            <x-ui.textarea name="description" :label="__('Description')" :value="old('description')" rows="4" />
            @include('tenant.materials.metadata-fields')

            <div class="flex gap-2 pt-2">
                <x-ui.button type="submit" icon="plus-lg">{{ __('Create') }}</x-ui.button>
                <x-ui.button :href="route('tenant.materials.index', $returnToMaterials)" variant="secondary">{{ __('Cancel') }}</x-ui.button>
            </div>
        </form>
    </x-ui.card>
@endsection
