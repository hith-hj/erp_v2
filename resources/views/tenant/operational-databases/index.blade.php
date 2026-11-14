@extends('layouts.tenant')

@section('heading', __('Operational databases'))

@section('subtitle', __('Only active databases granted to you are listed. Activating one changes the database for the entire workspace until changed again.'))

@section('content')
    <div class="space-y-3">
        @can('databases.manage-access')
            <x-ui.button :href="route('tenant.database-management.index')" variant="secondary">{{ __('Database access control') }}</x-ui.button>
        @endcan
        @can('databases.create')
            <x-ui.button :href="route('tenant.database-management.create')" icon="plus-lg">{{ __('Provision database') }}</x-ui.button>
        @endcan
        <x-ui.table.toolbar />
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <x-ui.table.heading sort="name">{{ __('Name') }}</x-ui.table.heading>
                    <x-ui.table.heading sort="driver">{{ __('Driver') }}</x-ui.table.heading>
                    <x-ui.table.heading sort="size_bytes">{{ __('Size') }}</x-ui.table.heading>
                    <x-ui.table.heading>{{ __('Status') }}</x-ui.table.heading>
                    <x-ui.table.heading><span class="sr-only">{{ __('Actions') }}</span></x-ui.table.heading>
                </tr>
            </x-slot:head>

            @forelse ($operationalDatabases as $operationalDatabase)
                <x-ui.table.row>
                    <x-ui.table.cell class="font-medium">
                        {{ $operationalDatabase->name }}

                        @if ($operationalDatabase->is_default)
                            <x-ui.badge tone="info" class="ms-1">{{ __('default') }}</x-ui.badge>
                        @endif

                        @if ($operationalDatabase->id === $selectedId)
                            <x-ui.badge tone="success" class="ms-1">{{ __('selected') }}</x-ui.badge>
                        @endif
                    </x-ui.table.cell>

                    <x-ui.table.cell>{{ $operationalDatabase->driver->value }}</x-ui.table.cell>

                    <x-ui.table.cell numeric>
                        {{ number_format($operationalDatabase->size_bytes / 1048576, 2) }} MB
                    </x-ui.table.cell>

                    <x-ui.table.cell>
                        <x-ui.badge :tone="$operationalDatabase->status->value === 'active' ? 'success' : 'warning'">
                            {{ __($operationalDatabase->status->value) }}
                        </x-ui.badge>
                    </x-ui.table.cell>

                    <x-ui.table.cell class="text-end">
                        @can('databases.select')
                        <form method="POST" action="{{ route('tenant.operational-databases.select') }}" data-confirm="{{ __('Activate this database for the entire workspace? All users with access will use it on their next request.') }}">
                            @csrf
                            <input type="hidden" name="database" value="{{ $operationalDatabase->id }}">
                            <x-ui.button type="submit" size="sm">{{ __('Activate database') }}</x-ui.button>
                        </form>
                        @endcan
                    </x-ui.table.cell>
                </x-ui.table.row>
            @empty
                <x-ui.table.row>
                    <x-ui.table.cell colspan="5">
                        <x-ui.empty-state
                            icon="hdd-stack"
                            :title="__('No operational databases have been granted to you yet.')"
                            compact
                        />
                    </x-ui.table.cell>
                </x-ui.table.row>
            @endforelse
        </x-ui.table>
        <x-ui.table.pagination :paginator="$operationalDatabases" />
    </div>
@endsection
