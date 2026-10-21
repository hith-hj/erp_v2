@extends('layouts.tenant')

@section('heading', __('Manage operational databases'))
@section('subtitle', __('Provision databases and choose which users may access each one. Only active databases can be selected for work.'))

@section('content')
    <div class="space-y-3">
        <x-ui.button :href="route('tenant.operational-databases.index')" variant="secondary">{{ __('Select a database') }}</x-ui.button>

        <x-ui.card :title="__('Add operational database')">
            <form method="POST" action="{{ route('tenant.database-management.store') }}" class="space-y-3">
                @csrf
                <x-ui.input name="name" :label="__('Name')" :value="old('name')" />
                <x-ui.select name="driver" :label="__('Driver')" :selected="old('driver', 'sqlite')"
                             :options="['sqlite' => __('sqlite'), 'mysql' => __('mysql')]" />
                <x-ui.checkbox name="is_default" value="1" :label="__('Make default')" />
                <x-ui.button type="submit">{{ __('Provision database') }}</x-ui.button>
            </form>
        </x-ui.card>

        {{ $users->links() }}
        <p>{{ __('Access changes apply only to users shown on this page.') }}</p>
        @forelse ($databases as $database)
            <x-ui.card :title="$database->name">
                <p class="mb-3">{{ __($database->status->value) }}{{ $database->is_default ? ' · '.__('Default') : '' }}</p>
                @if ($users->isNotEmpty())
                    <form method="POST" action="{{ route('tenant.database-management.access', $database) }}" class="space-y-3"
                          data-confirm="{{ __('Update access to :name? Removed users lose access immediately.', ['name' => $database->name]) }}">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="users_page" value="{{ $users->currentPage() }}">
                        <input type="hidden" name="databases_page" value="{{ $databases->currentPage() }}">
                        @foreach ($users as $user)
                            <input type="hidden" name="scope[]" value="{{ $user->id }}">
                            <x-ui.checkbox name="users[]" :value="$user->id" :id="'access-'.$database->id.'-'.$user->id"
                                           :label="$user->name.' ('.$user->email.')'"
                                           :checked="$grants->get($database->id, collect())->contains('user_id', $user->id)" />
                        @endforeach
                        <x-ui.button type="submit" variant="secondary">{{ __('Save access') }}</x-ui.button>
                    </form>
                @endif
            </x-ui.card>
        @empty
            <x-ui.empty-state :title="__('No operational databases have been provisioned.')" />
        @endforelse
        {{ $databases->links() }}
    </div>
@endsection
