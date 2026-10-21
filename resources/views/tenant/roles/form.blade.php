@extends('layouts.tenant')
@section('title', $role->exists ? __('Edit role') : __('New role'))
@section('heading', $role->exists ? __('Edit role') : __('New role'))
@section('content')
    @if ($role->name === 'admin')
        <x-ui.card><p>{{ __('The administrator role is protected.') }}</p></x-ui.card>
    @else
        <form method="POST" action="{{ $role->exists ? route('tenant.roles.update', $role) : route('tenant.roles.store') }}" class="space-y-4">
            @csrf
            @if ($role->exists) @method('PUT') @endif
            <x-ui.input name="name" :label="__('Role name')" :value="old('name', $role->name)" :hint="__('Use lowercase letters, numbers, underscores, or hyphens; start with a letter.')" required maxlength="100" />
            <x-ui.card :title="__('Permissions')">
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($permissions as $permission)
                        <x-ui.checkbox name="permissions[]" :id="'permission-'.$permission->id" :value="$permission->id" :label="$permission->name" :checked="in_array($permission->id, old('permissions', $role->exists ? $role->permissions->modelKeys() : []), true)" />
                    @endforeach
                </div>
            </x-ui.card>
            <x-ui.button type="submit">{{ __('Save role') }}</x-ui.button>
        </form>
    @endif
    <div class="mt-4"><x-ui.button :href="route('tenant.roles.index')" variant="secondary">{{ __('Back to roles') }}</x-ui.button></div>
@endsection
