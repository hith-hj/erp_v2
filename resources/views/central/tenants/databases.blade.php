@extends('layouts.central')

@section('title', $tenant->name.' · '.__('Databases'))
@section('heading', $tenant->name.' · '.__('Databases'))

@section('subtitle', __('Primary and operational databases registered for this tenant.'))

@section('crumbs')
    <li><a href="{{ route('central.tenants.index') }}">{{ __('Tenants') }}</a></li>
    <li><a href="{{ route('central.tenants.show', $tenant) }}">{{ $tenant->name }} {{ __('Databases') }}</a></li>
@endsection

@section('actions')
    <x-ui.button :href="route('central.tenants.show', $tenant)" variant="secondary" icon="arrow-left">{{ __('Back') }}</x-ui.button>
@endsection

@section('content')
    <p class="mb-4 text-sm text-slate-600 dark:text-slate-400">{{ __('tenant-driver.migration_help') }}</p>
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <x-ui.table.toolbar />
            <x-ui.table>
                <x-slot:head>
                    <tr>
                        <x-ui.table.heading sort="name">{{ __('Name') }}</x-ui.table.heading>
                        <x-ui.table.heading sort="type">{{ __('Type') }}</x-ui.table.heading>
                        <x-ui.table.heading sort="driver">{{ __('Driver') }}</x-ui.table.heading>
                        <x-ui.table.heading sort="status">{{ __('Status') }}</x-ui.table.heading>
                        <x-ui.table.heading sort="size_bytes" align="end">{{ __('Size') }}</x-ui.table.heading>
                        <x-ui.table.heading>{{ __('tenant-driver.migration') }}</x-ui.table.heading>
                    </tr>
                </x-slot:head>

                @forelse ($databases as $database)
                    <x-ui.table.row>
                        <x-ui.table.cell class="font-medium">
                            {{ $database->name }}

                            @if ($database->is_default)
                                <x-ui.badge tone="info" class="ms-1">{{ __('default') }}</x-ui.badge>
                            @endif
                        </x-ui.table.cell>

                        <x-ui.table.cell>{{ __($database->type->value) }}</x-ui.table.cell>
                        <x-ui.table.cell>{{ $database->driver->value }}</x-ui.table.cell>

                        <x-ui.table.cell>
                            <x-ui.badge :tone="$database->status->value === 'active' ? 'success' : 'warning'">
                                {{ __($database->status->value) }}
                            </x-ui.badge>
                        </x-ui.table.cell>

                        <x-ui.table.cell numeric>
                            {{ number_format($database->size_bytes / 1048576, 3) }} MB
                        </x-ui.table.cell>
                        <x-ui.table.cell>@include('central.tenants._database-migration')</x-ui.table.cell>
                    </x-ui.table.row>
                @empty
                    <x-ui.table.row>
                        <x-ui.table.cell colspan="6">
                            <x-ui.empty-state icon="hdd-stack" :title="__('No databases.')" compact />
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforelse
            </x-ui.table>
            <x-ui.table.pagination :paginator="$databases" />
        </div>

        <x-ui.card class="self-start" body-class="space-y-4" :title="__('Add operational database')">
            <form method="POST" action="{{ route('central.tenants.databases.store', $tenant) }}" class="space-y-3">
                @csrf

                <x-ui.input name="name" :label="__('Name')" icon="hdd" :value="old('name')" :placeholder="__('germany')" />

                <p class="text-sm text-slate-600 dark:text-slate-400">{{ __('tenant-driver.new_database', ['driver' => $tenant->operational_database_driver->value]) }}</p>

                <x-ui.checkbox name="is_default" value="1" :label="__('Make default')" />

                <x-ui.button type="submit" variant="secondary" class="w-full">{{ __('Provision database') }}</x-ui.button>
            </form>
        </x-ui.card>
    </div>
@endsection
