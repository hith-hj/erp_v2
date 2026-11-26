@extends('layouts.tenant')

@section('heading', __('Operational databases'))

@section('subtitle', __('database-details.list_help'))

@section('content')
    <div class="space-y-3">
        @can('databases.manage-access')
            <x-ui.button :href="route('tenant.database-management.index')" variant="secondary">{{ __('Database access control') }}</x-ui.button>
        @endcan
        @can('databases.create')
            <x-ui.button :href="route('tenant.database-management.create')" icon="plus-lg">{{ __('Provision database') }}</x-ui.button>
        @endcan

        <x-ui.table>
            <x-slot:toolbar><x-ui.table.toolbar embedded :page-size="true" /></x-slot:toolbar>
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
                        <a href="{{ route('tenant.operational-databases.show', $operationalDatabase) }}" class="text-primary underline underline-offset-4">{{ $operationalDatabase->name }}</a>

                        @if ($operationalDatabase->is_default)
                            <x-ui.badge tone="info" class="ms-1">{{ __('default') }}</x-ui.badge>
                        @endif

                        @if ($operationalDatabase->id === $selectedId)
                            <x-ui.badge tone="success" class="ms-1">{{ __('selected') }}</x-ui.badge>
                        @endif
                    </x-ui.table.cell>

                    <x-ui.table.cell>{{ $operationalDatabase->driver->value }}</x-ui.table.cell>

                    <x-ui.table.cell numeric>
                        {{ number_format($operationalDatabase->size_bytes / 1048576, 3) }} MB
                    </x-ui.table.cell>

                    <x-ui.table.cell>
                        <x-ui.badge :tone="$operationalDatabase->status->value === 'active' ? 'success' : 'warning'">
                            {{ $operationalDatabase->status === \App\Enums\DatabaseStatus::ARCHIVED ? __('database-details.archived') : ($operationalDatabase->is_default ? __('database-details.active') : __('database-details.available')) }}
                        </x-ui.badge>
                    </x-ui.table.cell>

                    <x-ui.table.cell class="text-end">
                        <div class="flex flex-wrap justify-end gap-2">
                        <x-ui.button :href="route('tenant.operational-databases.show', $operationalDatabase)" variant="secondary" size="sm">{{ __('database-details.details') }}</x-ui.button>
                        @can('databases.select')
                        @if (! $operationalDatabase->is_default && $operationalDatabase->status === \App\Enums\DatabaseStatus::ACTIVE)
                        <form method="POST" action="{{ route('tenant.operational-databases.select') }}" data-confirm="{{ __('Switch the workspace to :name? All users with access will use this database on their next request.', ['name' => $operationalDatabase->name]) }}">
                            @csrf
                            <input type="hidden" name="database" value="{{ $operationalDatabase->id }}">
                            <x-ui.button type="submit" size="sm">{{ __('database-details.activate') }}</x-ui.button>
                        </form>
                        @endif
                        @endcan
                        </div>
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
            <x-slot:footer><x-ui.table.pagination :paginator="$operationalDatabases" compact /></x-slot:footer>
        </x-ui.table>
    </div>
@endsection
