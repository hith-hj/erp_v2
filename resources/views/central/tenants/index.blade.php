@extends('layouts.central')

@section('heading', 'Tenants')

@section('content')
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            <x-ui.table>
                <x-slot:head>
                    <tr>
                        <x-ui.table.heading>Name</x-ui.table.heading>
                        <x-ui.table.heading>Status</x-ui.table.heading>
                        <x-ui.table.heading>Domains</x-ui.table.heading>
                        <x-ui.table.heading>Databases</x-ui.table.heading>
                        <x-ui.table.heading><span class="sr-only">Actions</span></x-ui.table.heading>
                    </tr>
                </x-slot:head>

                @forelse ($tenants as $tenant)
                    <x-ui.table.row>
                        <x-ui.table.cell class="font-medium">{{ $tenant->name }}</x-ui.table.cell>
                        <x-ui.table.cell>
                            <x-ui.badge :tone="$tenant->status->value === 'active' ? 'success' : 'neutral'">
                                {{ $tenant->status->value }}
                            </x-ui.badge>
                        </x-ui.table.cell>
                        <x-ui.table.cell>{{ $tenant->domains_count }}</x-ui.table.cell>
                        <x-ui.table.cell>{{ $tenant->databases_count }}</x-ui.table.cell>
                        <x-ui.table.cell class="text-end">
                            <x-ui.button :href="route('central.tenants.show', $tenant)" variant="ghost" size="sm">
                                View
                            </x-ui.button>
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @empty
                    <x-ui.table.row>
                        <x-ui.table.cell colspan="5">
                            <x-ui.empty-state icon="buildings" title="No tenants yet." compact />
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforelse
            </x-ui.table>

            <div class="text-sm">
                {{ $tenants->links() }}
            </div>
        </div>

        <x-ui.card title="Provision a tenant">
            <form method="POST" action="{{ route('central.tenants.store') }}" class="space-y-3">
                @csrf

                <x-ui.input name="name" label="Name" icon="person-badge" :value="old('name')" required />

                <x-ui.input name="domain" label="Primary domain" icon="globe" :value="old('domain')"
                            placeholder="acme.localhost" required />

                <x-ui.input name="admin_email" type="email" label="Tenant admin email" icon="envelope"
                            :value="old('admin_email')" required />

                <x-ui.input name="admin_password" type="password" label="Tenant admin password" icon="lock"
                            required minlength="8" />

                <x-ui.select name="plan" label="Plan" placeholder="System default"
                             :options="$plans->mapWithKeys(fn ($plan) => [$plan->id => $plan->name])->all()" />

                <x-ui.select name="driver" label="Database driver" :selected="old('driver', 'sqlite')"
                             :options="['sqlite' => 'sqlite', 'mysql' => 'mysql']" />

                <x-ui.button type="submit" variant="secondary" class="w-full">Provision</x-ui.button>
            </form>
        </x-ui.card>
    </div>
@endsection
