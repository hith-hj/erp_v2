@extends('layouts.central')

@section('title', __('Tenants'))
@section('heading', __('Tenants'))
@section('subtitle', __('Manage workspaces, subscriptions, and operational databases.'))

@section('actions')
<x-ui.modal name="new-tenant" :initially-open="$errors->any()" :title="__('Create Tenant')" triggerIcon="plus" triggerLabel="New Tenant" triggerVariant="secondary">
    <x-ui.card>
        <form method="POST" action="{{ route('central.tenants.store') }}" class="space-y-3">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input name="name" :label="__('Name')" icon="person-badge" :value="old('name')" required />

                <x-ui.input name="domain" :label="__('Primary domain')" icon="globe" :value="old('domain')"
                            :placeholder="__('acme.localhost')" required />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input name="admin_email" type="email" :label="__('Tenant admin email')" icon="envelope"
                            :value="old('admin_email')" required />

                <x-ui.input name="admin_password" type="password" :label="__('Tenant admin password')" icon="lock"
                            required minlength="8" />
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.select name="plan" :label="__('Plan')" :placeholder="__('System default')"
                            :options="$plans->mapWithKeys(fn ($plan) => [$plan->id => $plan->name])->all()" />
                <x-ui.select name="driver" :label="__('Database driver')" :selected="old('driver', 'sqlite')"
                :options="['sqlite' => __('sqlite'), 'mysql' => __('mysql')]" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input name="plan_starts_at" type="date" :label="__('Term starts')"
                            :value="old('plan_starts_at')" :hint="__('Blank = today.')" />

                <x-ui.input name="plan_ends_at" type="date" :label="__('Term ends')"
                            :value="old('plan_ends_at')" :hint="__('Blank = perpetual.')" />
            </div>                

            <p class="text-xs text-slate-500 dark:text-slate-400">
                Negotiated limits and feature overrides live on the tenant's
                subscription screen, which is linked from the tenant list.
            </p>

            <x-ui.button type="submit" variant="primary" class="w-full">{{ __('Create') }}</x-ui.button>
        </form>
    </x-ui.card>
</x-ui.modal>
@endsection

@section('content')
    {{-- <div class="grid gap-6 lg:grid-cols-4"> --}}
    <div class="flex flex-col justify-center items-center gap-12 ">
        <div class="w-full space-y-4">
            <x-ui.table.toolbar />
            <x-ui.table>
                <x-slot:head>
                    <tr>
                        <x-ui.table.heading sort="name">{{ __('Name') }}</x-ui.table.heading>
                        <x-ui.table.heading sort="status">{{ __('Status') }}</x-ui.table.heading>
                        <x-ui.table.heading>{{ __('Domains') }}</x-ui.table.heading>
                        <x-ui.table.heading>{{ __('Databases') }}</x-ui.table.heading>
                        <x-ui.table.heading><span class="sr-only">{{ __('Actions') }}</span></x-ui.table.heading>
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
                                {{ __($tenant->status->value) }}
                            </x-ui.badge>
                        </x-ui.table.cell>

                        <x-ui.table.cell>{{ $tenant->domains_count }}</x-ui.table.cell>
                        <x-ui.table.cell>{{ $tenant->databases_count }}</x-ui.table.cell>

                        <x-ui.table.cell class="text-end">
                            <x-ui.button :href="route('central.tenants.show', $tenant)" variant="ghost" size="sm">{{ __('View') }}</x-ui.button>

                            <x-ui.button :href="route('central.subscriptions.show', $tenant)" variant="ghost" size="sm">{{ __('Subscription') }}</x-ui.button>

                            {{--
                                Only offer a move the lifecycle allows. A
                                deleted or mid-deletion tenant is shown, but
                                with no switch next to it — the button list is
                                derived from the same rule the action enforces.
                            --}}
                            @if ($tenant->status->canTransitionTo(\App\Enums\TenantStatus::SUSPENDED))
                                <form method="POST" action="{{ route('central.tenants.suspend', $tenant) }}"
                                      class="inline-block ms-1"
                                      data-confirm="{{ __('Suspend :name? Its subscription keeps running.', ['name' => $tenant->name]) }}">
                                    @csrf
                                    <x-ui.button type="submit" variant="ghost" size="sm">{{ __('Suspend') }}</x-ui.button>
                                </form>
                            @endif

                            @if ($tenant->status->canTransitionTo(\App\Enums\TenantStatus::ACTIVE))
                                <form method="POST" action="{{ route('central.tenants.activate', $tenant) }}"
                                      class="inline-block ms-1">
                                    @csrf
                                    <x-ui.button type="submit" variant="ghost" size="sm">{{ __('Activate') }}</x-ui.button>
                                </form>
                            @endif
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @empty
                    <x-ui.table.row>
                        <x-ui.table.cell colspan="5">
                            <x-ui.empty-state icon="buildings" :title="__('No tenants yet.')" compact />
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforelse
            </x-ui.table>

            <div class="text-sm">
                <x-ui.table.pagination :paginator="$tenants" />
            </div>
        </div>        
    </div>
@endsection
