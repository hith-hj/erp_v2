@extends('layouts.tenant')

@section('heading', __('Move material'))
@section('subtitle', $material->name)
@section('crumbs')
    <li><a href="{{ route('tenant.materials.index', ['view' => 'tree']) }}">{{ __('Materials') }}</a></li>
@endsection

@section('content')
    <div class="mx-auto max-w-3xl">
        @include('tenant.materials.parent-search')
        <x-ui.card :title="__('Move material')" :subtitle="__('Child materials move with this material.')">
            <form method="POST" action="{{ route('tenant.materials.move', $material->id) }}" class="space-y-4">
                @csrf
                @method('PATCH')
                <input type="hidden" name="version" value="{{ $material->version }}">
                <x-ui.select name="parent_id" :label="__('Parent material')" :value="$material->parent?->trashed() ? null : $material->parent_id"
                    :options="$parents->pluck('name', 'id')" :placeholder="__('Move to root')" />
                @error('version')
                    <p role="alert" class="text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @enderror
                <div class="flex flex-wrap gap-2">
                    <x-ui.button type="submit" icon="arrow-left-right">{{ __('Move') }}</x-ui.button>
                    <x-ui.button :href="route('tenant.materials.index', ['view' => 'tree', 'branch' => $material->parent_id])" variant="secondary">{{ __('Cancel') }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>
    </div>
@endsection
