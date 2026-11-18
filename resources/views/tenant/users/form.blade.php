@extends('layouts.tenant')
@section('title', $managedUser->exists ? __('Edit user') : __('New user'))
@section('heading', $managedUser->exists ? __('Edit user') : __('New user'))
@section('content')
    <form method="POST" action="{{ $managedUser->exists ? route('tenant.users.update', $managedUser) : route('tenant.users.store') }}" class="space-y-5">
        @csrf
        @if ($managedUser->exists) @method('PUT') @endif
        <x-ui.card :title="__('Account details')">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input name="name" :label="__('Name')" :value="old('name', $managedUser->name)" required maxlength="255" />
                <x-ui.input name="email" type="email" :label="__('Email')" :value="old('email', $managedUser->email)" required maxlength="255" />
                <x-ui.input name="password" type="password" :label="$managedUser->exists ? __('New password (leave blank to keep current)') : __('Password')" autocomplete="new-password" minlength="8" :required="! $managedUser->exists" />
                <x-ui.input name="password_confirmation" type="password" :label="__('Confirm password')" autocomplete="new-password" minlength="8" />
                <x-ui.input name="phone_number" type="tel" :label="__('Phone')" :value="old('phone_number', $managedUser->profile?->phone_number)" maxlength="50" />
                <x-ui.input name="phone_number_secondary" type="tel" :label="__('Secondary phone')" :value="old('phone_number_secondary', $managedUser->profile?->phone_number_secondary)" maxlength="50" />
                <x-ui.input name="address" :label="__('Address')" :value="old('address', $managedUser->profile?->address)" maxlength="1000" />
            </div>
        </x-ui.card>
        <x-ui.card :title="__('Roles')">
            <div class="space-y-3">
                @foreach ($roles as $role)
                    <div>
                        <x-ui.checkbox name="roles[]" :id="'role-'.$role->id" :value="$role->id" :label="$role->name" :checked="in_array($role->id, old('roles', $managedUser->exists ? $managedUser->roles->modelKeys() : []), true)" />
                        <p class="text-xs text-slate-500">{{ $role->permissions->pluck('name')->join(', ') ?: __('No permissions') }}</p>
                    </div>
                @endforeach
            </div>
        </x-ui.card>
        <x-ui.document-section :title="__('Additional permissions')">
            <x-ui.help :text="__('These permissions are added to those inherited from roles. Unchecking one does not remove a permission granted by a role.')" />
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($permissions as $permission)
                    <x-ui.checkbox name="permissions[]" :id="'permission-'.$permission->id" :value="$permission->id" :label="$permission->name" :checked="in_array($permission->id, old('permissions', $managedUser->exists ? $managedUser->permissions->modelKeys() : []), true)" />
                @endforeach
            </div>
        </x-ui.document-section>
        <x-ui.help :text="__('Only administrators manage users and roles. Database managers manage database grants. Employees use the active default database and need an explicit grant.')" />
        <div class="flex gap-3">
            <x-ui.button type="submit">{{ __('Save user') }}</x-ui.button>
            <x-ui.button :href="$managedUser->exists ? route('tenant.users.show', $managedUser) : route('tenant.users.index')" variant="secondary">{{ __('Cancel') }}</x-ui.button>
        </div>
    </form>
@endsection
