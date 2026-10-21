@extends('layouts.tenant')
@section('title', __('Users'))
@section('heading', __('Users'))
@section('subtitle', __('Manage employee accounts, permissions, and operational database access.'))
@section('actions')
    <x-ui.button :href="route('tenant.users.create')" icon="plus-lg">{{ __('New user') }}</x-ui.button>
    <x-ui.button :href="route('tenant.roles.index')" variant="secondary">{{ __('Roles and permissions') }}</x-ui.button>
@endsection
@section('content')
    <div class="space-y-4">
        <form method="GET" class="flex flex-wrap items-end gap-3">
            <x-ui.input name="search" :label="__('Search name or email')" :value="request('search')" />
            <x-ui.select name="status" :label="__('Status')" :selected="request('status')" :options="['' => __('All current users'), 'active' => __('Active'), 'suspended' => __('Suspended'), 'deleted' => __('Deleted')]" />
            <x-ui.button type="submit" variant="secondary">{{ __('Filter') }}</x-ui.button>
        </form>
        <x-ui.table>
            <x-slot:head><tr>
                <x-ui.table.heading>{{ __('User') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Status') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Roles') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Database grants') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Actions') }}</x-ui.table.heading>
            </tr></x-slot:head>
            @forelse ($users as $managedUser)
                <x-ui.table.row>
                    <x-ui.table.cell><div class="font-medium">{{ $managedUser->name }}</div><div>{{ $managedUser->email }}</div></x-ui.table.cell>
                    <x-ui.table.cell>{{ $managedUser->trashed() ? __('Deleted') : ($managedUser->is_active ? __('Active') : __('Suspended')) }}</x-ui.table.cell>
                    <x-ui.table.cell>{{ $managedUser->roles->pluck('name')->join(', ') ?: __('None') }}</x-ui.table.cell>
                    <x-ui.table.cell>{{ $managedUser->databases_count }}</x-ui.table.cell>
                    <x-ui.table.cell><x-ui.button :href="route('tenant.users.show', $managedUser->id)" variant="ghost" size="sm">{{ __('View and audit') }}</x-ui.button></x-ui.table.cell>
                </x-ui.table.row>
            @empty
                <x-ui.table.row><x-ui.table.cell colspan="5">{{ __('No users match these filters.') }}</x-ui.table.cell></x-ui.table.row>
            @endforelse
        </x-ui.table>
        {{ $users->links() }}
    </div>
@endsection
