@extends('layouts.tenant')
@section('title', __('Users'))
@section('heading', __('Users'))
@section('subtitle', __('Manage employee accounts, permissions, and operational database access.'))
@section('actions')
    @can('users.export')
        <x-ui.button variant="secondary" :href="route('tenant.users.export', request()->only('search', 'status'))">{{ __('Export CSV') }}</x-ui.button>
        <x-ui.button variant="secondary" onclick="window.print()">{{ __('Print current page') }}</x-ui.button>
    @endcan
    <x-ui.button :href="route('tenant.users.create')" icon="plus-lg">{{ __('New user') }}</x-ui.button>
    <x-ui.button :href="route('tenant.roles.index')" variant="secondary">{{ __('Roles and permissions') }}</x-ui.button>
@endsection
@section('content')
    <div class="space-y-4">

        <x-ui.table>
            <x-slot:toolbar>
                <x-ui.table.toolbar embedded :page-size="true" :search-label="__('Search name or email')">
                    <div class="ui-toolbar-filter">
                        <label for="status" class="text-xs text-slate-600 dark:text-slate-400">{{ __('Status') }}</label>
                        <x-ui.select name="status" :selected="request('status')" :options="['' => __('All current users'), 'active' => __('Active'), 'suspended' => __('Suspended'), 'deleted' => __('Deleted')]" />
                    </div>
                </x-ui.table.toolbar>
            </x-slot:toolbar>
            <x-slot:head><tr>
                <x-ui.table.heading sort="name">{{ __('User') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Status') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Roles') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Database grants') }}</x-ui.table.heading>
                <x-ui.table.heading align="end">{{ __('Actions') }}</x-ui.table.heading>
            </tr></x-slot:head>
            @forelse ($users as $managedUser)
                <x-ui.table.row>
                    <x-ui.table.cell><div class="font-medium">{{ $managedUser->name }}</div><div>{{ $managedUser->email }}</div></x-ui.table.cell>
                    <x-ui.table.cell>{{ $managedUser->trashed() ? __('Deleted') : ($managedUser->is_active ? __('Active') : __('Suspended')) }}</x-ui.table.cell>
                    <x-ui.table.cell>{{ $managedUser->roles->pluck('name')->join(', ') ?: __('None') }}</x-ui.table.cell>
                    <x-ui.table.cell>{{ $managedUser->databases_count }}</x-ui.table.cell>
                    <x-ui.table.actions>
                        <x-ui.table.action :href="route('tenant.users.show', $managedUser->id)" icon="eye">{{ __('View and audit') }}</x-ui.table.action>
                    </x-ui.table.actions>
                </x-ui.table.row>
            @empty
                <x-ui.table.row><x-ui.table.cell colspan="5">{{ __('No users match these filters.') }}</x-ui.table.cell></x-ui.table.row>
            @endforelse
            <x-slot:footer><x-ui.table.pagination :paginator="$users" compact /></x-slot:footer>
        </x-ui.table>
    </div>
@endsection
