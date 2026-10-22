@extends('layouts.central')

@section('title', __('Tenant administrators'))
@section('heading', __('Tenant administrators'))
@section('subtitle', $tenant->name)

@section('crumbs')
    <li><a href="{{ route('central.tenants.index') }}">{{ __('Tenants') }}</a></li>
    <li><a href="{{ route('central.tenants.show', $tenant) }}">{{ $tenant->name }}</a></li>
@endsection

@section('actions')
    <x-ui.button :href="route('central.tenants.show', $tenant)" variant="secondary" icon="arrow-left">{{ __('Back to tenant') }}</x-ui.button>
@endsection

@section('content')
    <div class="space-y-4">
        <x-ui.alert>{{ __('Leave the password empty to keep it. Resetting a password signs out this tenant’s sessions.') }}</x-ui.alert>
        <div class="grid items-start gap-6 xl:grid-cols-2">
        @forelse ($admins as $admin)
            <x-ui.card body-class="space-y-4" :title="$admin->name">
                <form method="POST" action="{{ route('central.tenants.admins.update', [$tenant, $admin->id]) }}"
                      data-confirm="{{ __('Update administrator :name?', ['name' => $admin->name]) }}" class="space-y-3">
                    @csrf
                    @method('PUT')
                    <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.input name="name" :id="'name-'.$admin->id" :label="__('Name')" :value="$admin->name" required />
                    <x-ui.input name="email" :id="'email-'.$admin->id" type="email" :label="__('Email')" :value="$admin->email" required />
                    <x-ui.input name="password" :id="'password-'.$admin->id" type="password" :label="__('New password')" autocomplete="new-password" minlength="12" />
                    <x-ui.input name="password_confirmation" :id="'confirmation-'.$admin->id" type="password" :label="__('Confirm password')" autocomplete="new-password" />
                    </div>
                    <x-ui.button type="submit" icon="check-lg">{{ __('Save administrator') }}</x-ui.button>
                </form>
            </x-ui.card>
        @empty
            <x-ui.empty-state :title="__('No tenant administrators found.')" />
        @endforelse
        </div>
    </div>
@endsection
