@extends('layouts.tenant')

@section('heading', __('Operational databases'))

@section('subtitle', __('Only databases you have been granted access to are listed. Selecting one changes which operational database this session reads and writes.'))

@section('content')
    <div class="space-y-3">
        @if (tenant_can('manage-databases'))
            <x-ui.button :href="route('tenant.database-management.index')" variant="secondary">{{ __('Manage databases') }}</x-ui.button>
        @endif
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <x-ui.table.heading>{{ __('Name') }}</x-ui.table.heading>
                    <x-ui.table.heading>{{ __('Driver') }}</x-ui.table.heading>
                    <x-ui.table.heading>{{ __('Size') }}</x-ui.table.heading>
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
                        <form method="POST" action="{{ route('tenant.operational-databases.select') }}">
                            @csrf
                            <input type="hidden" name="database" value="{{ $operationalDatabase->id }}">
                            <x-ui.button type="submit" size="sm">{{ __('Select') }}</x-ui.button>
                        </form>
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
    </div>
@endsection
