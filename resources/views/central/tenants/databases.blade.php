@extends('layouts.central')

@section('heading', $tenant->name.'operational databases')

@section('subtitle', "Registry rows for this tenant's primary and operational databases.")

@section('crumbs')
    <li><a href="{{ route('central.tenants.index') }}">Tenants</a></li>
    <li><a href="{{ route('central.tenants.show', $tenant) }}">{{ $tenant->name }} Databases</a></li>
@endsection

@section('actions')
    <x-ui.button :href="route('central.tenants.show', $tenant)" variant="secondary" icon="arrow-left">
        Back
    </x-ui.button>
@endsection

@section('content')
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <x-ui.table>
                <x-slot:head>
                    <tr>
                        <x-ui.table.heading>Name</x-ui.table.heading>
                        <x-ui.table.heading>Type</x-ui.table.heading>
                        <x-ui.table.heading>Driver</x-ui.table.heading>
                        <x-ui.table.heading>Status</x-ui.table.heading>
                        <x-ui.table.heading>Size</x-ui.table.heading>
                    </tr>
                </x-slot:head>

                @forelse ($databases as $database)
                    <x-ui.table.row>
                        <x-ui.table.cell class="font-medium">
                            {{ $database->name }}

                            @if ($database->is_default)
                                <x-ui.badge tone="info" class="ms-1">default</x-ui.badge>
                            @endif
                        </x-ui.table.cell>

                        <x-ui.table.cell>{{ $database->type->value }}</x-ui.table.cell>
                        <x-ui.table.cell>{{ $database->driver->value }}</x-ui.table.cell>

                        <x-ui.table.cell>
                            <x-ui.badge :tone="$database->status->value === 'active' ? 'success' : 'warning'">
                                {{ $database->status->value }}
                            </x-ui.badge>
                        </x-ui.table.cell>

                        <x-ui.table.cell numeric>
                            {{ number_format($database->size_bytes / 1048576, 2) }} MB
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @empty
                    <x-ui.table.row>
                        <x-ui.table.cell colspan="5">
                            <x-ui.empty-state icon="hdd-stack" title="No databases." compact />
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforelse
            </x-ui.table>
        </div>

        <x-ui.card title="Add operational database">
            <form method="POST" action="{{ route('central.tenants.databases.store', $tenant) }}" class="space-y-3">
                @csrf

                <x-ui.input name="name" label="Name" icon="hdd" :value="old('name')" placeholder="germany" />

                <x-ui.select name="driver" label="Driver" :selected="old('driver', 'sqlite')"
                             :options="['sqlite' => 'sqlite', 'mysql' => 'mysql']" />

                <x-ui.checkbox name="is_default" value="1" label="Make default" />

                <x-ui.button type="submit" variant="secondary" class="w-full">Provision database</x-ui.button>
            </form>
        </x-ui.card>
    </div>
@endsection
