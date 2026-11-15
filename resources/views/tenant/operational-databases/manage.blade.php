@extends('layouts.tenant')

@section('title', __('Database access control'))
@section('heading', __('Database access control'))
@section('subtitle', __('Grant or revoke user access to existing operational databases.'))
@section('actions')
    @can('databases.create')
    <x-ui.button :href="route('tenant.database-management.create')" icon="plus-lg">{{ __('Provision database') }}</x-ui.button>
    @endcan
    <x-ui.button :href="route('tenant.operational-databases.index')" variant="secondary">{{ __('Select a database') }}</x-ui.button>
@endsection

@section('content')
    <div class="space-y-3">

        <form method="GET" class="flex flex-wrap items-end gap-3">
            <div class="min-w-64 flex-1"><x-ui.input name="user_search" :label="__('Search name or email')" :value="request('user_search')" /></div>
            <x-ui.button type="submit" variant="secondary">{{ __('Filter') }}</x-ui.button>
            <x-ui.button :href="request()->url()" variant="ghost">{{ __('Reset') }}</x-ui.button>
        </form>
        <x-ui.table.pagination :paginator="$users" />
        <x-ui.help :text="__('Access changes apply only to users shown on this page.')" />
        @forelse ($databases as $database)
            <x-ui.card :title="$database->name">
                <p class="mb-3">{{ __($database->status->value) }}{{ $database->is_default ? ' · '.__('Default') : '' }}</p>
                @if ($database->status === \App\Enums\DatabaseStatus::ACTIVE)
                    <details class="mb-5 rounded-lg border border-slate-200 p-4 dark:border-slate-700">
                        <summary class="cursor-pointer font-medium">{{ __('Bulk add access') }}</summary>
                        <form method="POST" action="{{ route('tenant.database-management.access', $database) }}" class="mt-4 space-y-3" data-confirm="{{ __('Add access for the selected recipients? Existing grants will be preserved.') }}">
                            @csrf @method('PUT')
                            <x-ui.database-grants :sources="$sources" :users="$grantUsers" :active-user-count="$activeUserCount" :prefix="$database->id" />
                            <x-ui.button type="submit" variant="secondary">{{ __('Add access') }}</x-ui.button>
                        </form>
                    </details>
                @endif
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
