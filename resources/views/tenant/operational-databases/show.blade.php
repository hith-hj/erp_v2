@extends('layouts.tenant')
@section('title', $database->name)
@section('heading', $database->name)
@section('subtitle', __('database-details.intro'))
@section('actions')
    <x-ui.button :href="route('tenant.operational-databases.index')" variant="secondary">
    {{ __('Operational databases') }}
    </x-ui.button>
@endsection
@section('content')
    <div class="space-y-5">
        @if ($unavailable ?? false)
            <x-ui.alert type="warning">{{ __('database-details.unavailable') }}</x-ui.alert>
        @endif
        <x-ui.card :title="__('database-details.summary')">
            <dl class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <div><dt class="text-sm text-slate-500 dark:text-slate-400">{{ __('Status') }}</dt><dd class="mt-1 font-semibold">{{ $database->status === \App\Enums\DatabaseStatus::ARCHIVED ? __('database-details.archived') : ($database->is_default ? __('database-details.active') : __('database-details.available')) }}</dd></div>
                <div><dt class="text-sm text-slate-500 dark:text-slate-400">{{ __('Size') }}</dt><dd class="mt-1 font-semibold">{{ number_format($database->size_bytes / 1048576, 3) }} MB</dd></div>
                <div><dt class="text-sm text-slate-500 dark:text-slate-400">{{ __('database-details.created') }}</dt><dd class="mt-1 font-semibold">{{ workspace_datetime($database->created_at, 'Y-m-d H:i') }}</dd></div>
                @if ($tables !== null)
                    <div><dt class="text-sm text-slate-500 dark:text-slate-400">{{ __('database-details.rows') }}</dt><dd class="mt-1 font-semibold">{{ number_format(array_sum($tables)) }}</dd></div>
                @endif
            </dl>

            <p class="mt-4 text-sm text-slate-600 dark:text-slate-400">{{ __('database-details.default_help') }}</p>

            @if ($database->status === \App\Enums\DatabaseStatus::ARCHIVED)
                <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">{{ __('database-details.archive_help') }}</p>
            @endif
        </x-ui.card>
        <x-ui.card :title="__('Actions')">
            <div class="flex flex-wrap gap-3">
                @if ($database->status === \App\Enums\DatabaseStatus::ACTIVE)
                    @can('databases.select')
                        @if ($database->is_default)
                            <form method="POST" action="{{ route('tenant.operational-databases.deactivate', $database) }}" data-confirm="{{ __('database-details.deactivate_confirm') }}">
                                @csrf
                                <x-ui.button type="submit" variant="secondary">{{ __('database-details.deactivate') }}</x-ui.button>
                            </form>
                        @else
                            <form method="POST" action="{{ route('tenant.operational-databases.select') }}" data-confirm="{{ __('Switch the workspace to :name? All users with access will use this database on their next request.', ['name' => $database->name]) }}">
                                @csrf
                                <input type="hidden" name="database" value="{{ $database->id }}">
                                <x-ui.button type="submit">{{ __('database-details.activate') }}</x-ui.button>
                            </form>
                        @endif
                    @endcan
                    @can('databases.archive')
                        <form method="POST" action="{{ route('tenant.operational-databases.archive', $database) }}" data-confirm="{{ __('database-details.archive_confirm') }}">
                            @csrf
                            <x-ui.button type="submit" variant="danger" :disabled="$database->is_default">{{ __('database-details.archive') }}</x-ui.button>
                        </form>
                    @endcan
                @else
                    @can('databases.restore')
                        <form method="POST" action="{{ route('tenant.operational-databases.restore', $database) }}">
                            @csrf
                            <x-ui.button type="submit">{{ __('database-details.restore') }}</x-ui.button>
                        </form>
                    @endcan
                @endif
                @can('databases.download')
                    @if ($database->driver === \App\Enums\DatabaseDriver::SQLITE)
                    <x-ui.button :href="route('tenant.operational-databases.download', $database)" variant="secondary">{{ __('database-details.download') }}</x-ui.button>
                    @endif
                @endcan
                @can('databases.manage-access')
                    <x-ui.button :href="route('tenant.database-management.index')" variant="secondary">{{ __('Database access control') }}</x-ui.button>
                @endcan
            </div>
            @can('databases.archive')
                @if ($database->is_default)
                    <p class="mt-4 text-sm text-slate-600 dark:text-slate-400">{{ __('database-details.archive_default_blocked') }}</p>
                @endif
            @endcan
            @can('databases.download')
                <p class="mt-4 text-sm text-slate-600 dark:text-slate-400">{{ __($database->driver === \App\Enums\DatabaseDriver::SQLITE ? 'database-details.download_help' : 'database-details.sqlite_only') }}</p>
            @endcan
        </x-ui.card>
    </div>
@endsection
