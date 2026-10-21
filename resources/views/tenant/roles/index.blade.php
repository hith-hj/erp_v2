@extends('layouts.tenant')
@section('title', __('Roles and permissions'))
@section('heading', __('Roles and permissions'))
@section('subtitle', __('Role permissions apply to every user holding that role. The administrator role is protected.'))
@section('actions')
    <x-ui.button :href="route('tenant.roles.create')">{{ __('New role') }}</x-ui.button>
    <x-ui.button :href="route('tenant.users.index')" variant="secondary">{{ __('Users') }}</x-ui.button>
@endsection
@section('content')
    <div class="space-y-3">
        @foreach ($roles as $role)
            <x-ui.card :title="$role->name">
                <p>{{ $role->users_count }} {{ __('users') }}</p>
                <p class="mb-3 break-words">{{ $role->permissions->pluck('name')->join(', ') ?: __('No permissions') }}</p>
                @if ($role->name !== 'admin')
                    <div class="flex gap-3">
                        <x-ui.button :href="route('tenant.roles.edit', $role)" variant="secondary">{{ __('Edit role') }}</x-ui.button>
                        @if ($role->users_count === 0)
                            <form method="POST" action="{{ route('tenant.roles.destroy', $role) }}" data-confirm="{{ __('Delete this role?') }}">
                                @csrf @method('DELETE')
                                <x-ui.button type="submit" variant="outline-danger">{{ __('Delete role') }}</x-ui.button>
                            </form>
                        @endif
                    </div>
                @endif
            </x-ui.card>
        @endforeach
        {{ $roles->links() }}
    </div>
@endsection
