@extends('layouts.central')

@section('title', 'Tenants')
@section('subtitle', 'Tenants mangamants')

@section('actions')
<x-ui.modal name="new tenant" title="Create Tenant" triggerIcon="plus" triggerLabel="New Tenant" triggerVariant="secondary">
    <x-ui.card>
        <form method="POST" action="{{ route('central.tenants.store') }}" class="space-y-3">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input name="name" label="Name" icon="person-badge" :value="old('name')" required />

                <x-ui.input name="domain" label="Primary domain" icon="globe" :value="old('domain')"
                            placeholder="acme.localhost" required />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input name="admin_email" type="email" label="Tenant admin email" icon="envelope"
                            :value="old('admin_email')" required />

                <x-ui.input name="admin_password" type="password" label="Tenant admin password" icon="lock"
                            required minlength="8" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.select name="plan" label="Plan" placeholder="System default"
                            :options="$plans->mapWithKeys(fn ($plan) => [$plan->id => $plan->name])->all()" />
                <x-ui.select name="driver" label="Database driver" :selected="old('driver', 'sqlite')"
                :options="['sqlite' => 'sqlite', 'mysql' => 'mysql']" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input name="plan_starts_at" type="date" label="Term starts"
                            :value="old('plan_starts_at')" hint="Blank = today." />

                <x-ui.input name="plan_ends_at" type="date" label="Term ends"
                            :value="old('plan_ends_at')" hint="Blank = perpetual." />
            </div>                

            <p class="text-xs text-slate-500 dark:text-slate-400">
                Negotiated limits and feature overrides live on the tenant's
                subscription screen, which is linked from the tenant list.
            </p>

            <x-ui.button type="submit" variant="primary" class="w-full">Create</x-ui.button>
        </form>
    </x-ui.card>
</x-ui.modal>
@endsection

@section('content')
    {{-- <div class="grid gap-6 lg:grid-cols-4"> --}}
    <div class="flex flex-col justify-center items-center gap-12 ">
        <div class="w-full">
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
                            <x-ui.badge :tone="match ($tenant->status->value) {
                                'active' => 'success',
                                'suspended' => 'warning',
                                'failed' => 'danger',
                                default => 'neutral',
                            }">
                                {{ $tenant->status->value }}
                            </x-ui.badge>
                        </x-ui.table.cell>

                        <x-ui.table.cell>{{ $tenant->domains_count }}</x-ui.table.cell>
                        <x-ui.table.cell>{{ $tenant->databases_count }}</x-ui.table.cell>

                        <x-ui.table.cell class="text-end">
                            <x-ui.button :href="route('central.tenants.show', $tenant)" variant="ghost" size="sm">
                                View
                            </x-ui.button>

                            <x-ui.button :href="route('central.subscriptions.show', $tenant)" variant="ghost" size="sm">
                                Subscription
                            </x-ui.button>

                            {{--
                                Only offer a move the lifecycle allows. A
                                deleted or mid-deletion tenant is shown, but
                                with no switch next to it — the button list is
                                derived from the same rule the action enforces.
                            --}}
                            @if ($tenant->status->canTransitionTo(\App\Enums\TenantStatus::SUSPENDED))
                                <form method="POST" action="{{ route('central.tenants.suspend', $tenant) }}"
                                      class="inline-block ms-1"
                                      onsubmit="return confirm('Suspend {{ $tenant->name }}? Its subscription keeps running.');">
                                    @csrf
                                    <x-ui.button type="submit" variant="ghost" size="sm">Suspend</x-ui.button>
                                </form>
                            @endif

                            @if ($tenant->status->canTransitionTo(\App\Enums\TenantStatus::ACTIVE))
                                <form method="POST" action="{{ route('central.tenants.activate', $tenant) }}"
                                      class="inline-block ms-1">
                                    @csrf
                                    <x-ui.button type="submit" variant="ghost" size="sm">Activate</x-ui.button>
                                </form>
                            @endif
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
    </div>
@endsection
