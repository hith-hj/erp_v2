@extends('layouts.tenant')

@section('heading', __('New material'))

@section('subtitle')
    {{ __('Created in') }} <span class="font-mono">{{ $operationalDatabase?->name ?? __('no operational database') }}</span>.
@endsection

@section('crumbs')
    <li><a href="{{ route('tenant.materials.index') }}">{{ __('Materials') }}</a></li>
@endsection

@section('content')
    <x-ui.card class="max-w-lg">
        <form method="POST" action="{{ route('tenant.materials.store') }}" class="space-y-4">
            @csrf

            <x-ui.input name="name" :label="__('Name')" icon="box-seam" :value="old('name')" required />

            <x-ui.textarea name="description" :label="__('Description')" :value="old('description')" rows="4" />

            <div class="flex gap-2 pt-2">
                <x-ui.button type="submit" icon="plus-lg">{{ __('Create') }}</x-ui.button>
                <x-ui.button :href="route('tenant.materials.index')" variant="secondary">{{ __('Cancel') }}</x-ui.button>
            </div>
        </form>
    </x-ui.card>
@endsection
