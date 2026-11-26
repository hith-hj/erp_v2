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

        <x-ui.table>
            <x-slot:toolbar><x-ui.table.toolbar embedded :page-size="true" /></x-slot:toolbar>
            <x-slot:head><tr>
                <x-ui.table.heading sort="name">{{ __('Name') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Users') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Permissions') }}</x-ui.table.heading>
                <x-ui.table.heading align="end">{{ __('Actions') }}</x-ui.table.heading>
            </tr></x-slot:head>
        @forelse ($roles as $role)
            <x-ui.table.row>
                <x-ui.table.cell class="font-medium">{{ $role->name }}</x-ui.table.cell>
                <x-ui.table.cell numeric>{{ $role->users_count }}</x-ui.table.cell>
                <x-ui.table.cell><p class="max-w-xl break-words">{{ $role->permissions->pluck('name')->join(', ') ?: __('No permissions') }}</p></x-ui.table.cell>
                <x-ui.table.actions>
                @if ($role->name !== 'admin')
                        <x-ui.table.action :href="route('tenant.roles.edit', $role)" icon="pencil">{{ __('Edit role') }}</x-ui.table.action>
                        @if ($role->users_count === 0)
                            <form method="POST" action="{{ route('tenant.roles.destroy', $role) }}" data-confirm="{{ __('Delete this role?') }}">
                                @csrf @method('DELETE')
                                <x-ui.table.action type="submit" icon="trash" destructive>{{ __('Delete role') }}</x-ui.table.action>
                            </form>
                        @endif
                @endif
                </x-ui.table.actions>
            </x-ui.table.row>
        @empty
            <x-ui.table.row><x-ui.table.cell colspan="4">{{ __('No results match these filters.') }}</x-ui.table.cell></x-ui.table.row>
        @endforelse
            <x-slot:footer><x-ui.table.pagination :paginator="$roles" compact /></x-slot:footer>
        </x-ui.table>
    </div>
@endsection
