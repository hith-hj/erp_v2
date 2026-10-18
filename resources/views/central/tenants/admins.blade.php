@extends('layouts.central')

@section('heading', __('Tenant administrators'))
@section('subtitle', $tenant->name)

@section('content')
    <div class="space-y-4">
        <x-ui.button :href="route('central.tenants.show', $tenant)" variant="secondary">{{ __('Back') }}</x-ui.button>
        <x-ui.alert>{{ __('Leave the password empty to keep it. Resetting a password signs out this tenant’s sessions.') }}</x-ui.alert>
        @forelse ($admins as $admin)
            <x-ui.card :title="$admin->name">
                <form method="POST" action="{{ route('central.tenants.admins.update', [$tenant, $admin->id]) }}"
                      data-confirm="{{ __('Update administrator :name?', ['name' => $admin->name]) }}" class="space-y-3">
                    @csrf
                    @method('PUT')
                    <x-ui.input name="name" :id="'name-'.$admin->id" :label="__('Name')" :value="$admin->name" required />
                    <x-ui.input name="email" :id="'email-'.$admin->id" type="email" :label="__('Email')" :value="$admin->email" required />
                    <x-ui.input name="password" :id="'password-'.$admin->id" type="password" :label="__('New password')" autocomplete="new-password" minlength="12" />
                    <x-ui.input name="password_confirmation" :id="'confirmation-'.$admin->id" type="password" :label="__('Confirm password')" autocomplete="new-password" />
                    <x-ui.button type="submit">{{ __('Save administrator') }}</x-ui.button>
                </form>
            </x-ui.card>
        @empty
            <x-ui.empty-state :title="__('No tenant administrators found.')" />
        @endforelse
    </div>
@endsection
