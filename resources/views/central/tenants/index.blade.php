@extends('layouts.central')

@section('title', __('Tenants'))
@section('heading', __('Tenants'))
@section('subtitle', __('Manage workspaces, subscriptions, and operational databases.'))

@section('actions')
<x-ui.modal name="new-tenant" :initially-open="$errors->any()" :title="__('Create Tenant')" triggerIcon="plus" :triggerLabel="__('New Tenant')" triggerVariant="primary">

        @php
            $suffix = normalize_host((string) config('tenancy.tenant_domain_suffix'));
            $domainInput = old('domain', '');
            if (is_string($domainInput) && str_ends_with($domainInput, '.'.$suffix)) {
                $domainInput = substr($domainInput, 0, -strlen('.'.$suffix));
            }
        @endphp
        <form method="POST" action="{{ route('central.tenants.store') }}" class="space-y-3"
              x-data="tenantDomain(@js(route('central.tenants.domain-availability')), @js($domainInput), @js([
                  'checking' => __('Checking domain availability…'),
                  'available' => __('Available'),
                  'failed' => __('Unable to check availability. Edit the subdomain to retry.'),
              ]))"
              @submit="if (status !== 'available') $event.preventDefault()">
            @csrf
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input name="name" :label="__('Name')" icon="person-badge" :value="old('name')" required />

                <div>
                    <label for="domain" class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">{{ __('Primary domain') }}</label>
                    <div class="flex items-center gap-2" dir="ltr">
                        <input id="domain" name="domain" x-model="domain" @input="scheduleCheck()"
                               value="{{ $domainInput }}" placeholder="acme" required maxlength="63"
                               pattern="[a-zA-Z0-9]([a-zA-Z0-9-]{0,61}[a-zA-Z0-9])?"
                               autocomplete="off" spellcheck="false" aria-describedby="domain-status domain-error"
                               :aria-invalid="status === 'unavailable'"
                               class="min-w-0 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-2 focus:ring-primary/40 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100 dark:placeholder:text-slate-400" />
                        <span class="shrink-0 text-sm text-slate-500 dark:text-slate-400">.{{ $suffix }}</span>
                    </div>
                    <p id="domain-status" role="status" aria-live="polite" class="mt-1 text-xs"
                       :class="status === 'available' ? 'text-green-600 dark:text-green-400' : 'text-slate-500 dark:text-slate-400'" x-text="message"></p>
                    @error('domain')<p id="domain-error" class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>@enderror
                </div>
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input name="admin_email" type="email" :label="__('Tenant admin email')" icon="envelope"
                            :value="old('admin_email')" required />

                <x-ui.input name="admin_password" type="password" :label="__('Tenant admin password')" icon="lock"
                            required minlength="8" />
            </div>
            <div class="grid gap-4 sm:grid-cols-1">
                <x-ui.select name="plan" :label="__('Plan')" :placeholder="__('System default')"
                            :options="$plans->mapWithKeys(fn ($plan) => [$plan->id => $plan->name])->all()" />
              {{-- <x-ui.help :text=" __('tenant-driver.help')" />--}}
            </div>
            <div class="grid gap-4 sm:grid-cols-2">
                            <x-ui.select name="driver" :label="__('tenant-driver.primary')" :selected="old('driver', 'sqlite')"
                :options="['sqlite' => 'SQLite', 'mysql' => 'MySQL']" />
                <x-ui.select name="operational_database_driver" :label="__('tenant-driver.label')" :selected="old('operational_database_driver', 'sqlite')" :options="['sqlite' => 'SQLite', 'mysql' => 'MySQL']" />
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.input name="plan_starts_at" type="date" :label="__('Term starts')"
                            :value="old('plan_starts_at')" :hint="__('Blank = today.')" />

                <x-ui.input name="plan_ends_at" type="date" :label="__('Term ends')"
                            :value="old('plan_ends_at')" :hint="__('Blank = perpetual.')" />
            </div>                

            <div class="grid gap-4 sm:grid-cols-3">
                @foreach (\App\Enums\AppChannel::cases() as $app)
                    <x-ui.select :name="'app_features['.$app->value.']'" :label="__($app->label())"
                        :value="(old('app_features') ?? [])[$app->value] ?? null"
                        :placeholder="__('Use plan default')" :options="['1' => __('Grant'), '0' => __('Revoke')]" />
                @endforeach
            </div>

            <x-ui.button type="submit" variant="primary" class="w-full" x-bind:disabled="status !== 'available'">{{ __('Create') }}</x-ui.button>
        </form>

</x-ui.modal>
@endsection

@section('content')
    <div class="space-y-4">
            <x-ui.table.toolbar />
            <x-ui.table>
                <x-slot:head>
                    <tr>
                        <x-ui.table.heading sort="name">{{ __('Name') }}</x-ui.table.heading>
                        <x-ui.table.heading sort="status">{{ __('Status') }}</x-ui.table.heading>
                        <x-ui.table.heading align="end">{{ __('Domains') }}</x-ui.table.heading>
                        <x-ui.table.heading align="end">{{ __('Databases') }}</x-ui.table.heading>
                        <x-ui.table.heading sort="created_at">{{ __('Created') }}</x-ui.table.heading>
                        <x-ui.table.heading align="end">{{ __('Actions') }}</x-ui.table.heading>
                    </tr>
                </x-slot:head>

                @forelse ($tenants as $tenant)
                    <x-ui.table.row>
                        <x-ui.table.cell>
                            <a href="{{ route('central.tenants.show', $tenant) }}"
                               class="font-semibold text-slate-900 hover:text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary dark:text-slate-100">
                                {{ $tenant->name }}
                            </a>
                        </x-ui.table.cell>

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

                        <x-ui.table.cell numeric>{{ $tenant->domains_count }}</x-ui.table.cell>
                        <x-ui.table.cell numeric>{{ $tenant->databases_count }}</x-ui.table.cell>
                        <x-ui.table.cell muted class="whitespace-nowrap">
                            <time datetime="{{ $tenant->created_at->toIso8601String() }}">{{ $tenant->created_at->format('Y-m-d') }}</time>
                        </x-ui.table.cell>

                        <x-ui.table.actions>
                            <x-ui.table.action :href="route('central.tenants.show', $tenant)" icon="eye">{{ __('View') }}</x-ui.table.action>

                            <x-ui.table.action :href="route('central.subscriptions.show', $tenant)" icon="credit-card">{{ __('Subscription') }}</x-ui.table.action>

                            {{--
                                Only offer a move the lifecycle allows. A
                                deleted or mid-deletion tenant is shown, but
                                with no switch next to it — the button list is
                                derived from the same rule the action enforces.
                            --}}
                            @if ($tenant->status->canTransitionTo(\App\Enums\TenantStatus::SUSPENDED))
                                <form method="POST" action="{{ route('central.tenants.suspend', $tenant) }}"
                                      data-confirm="{{ __('Suspend :name? Its subscription keeps running.', ['name' => $tenant->name]) }}">
                                    @csrf
                                    <x-ui.table.action type="submit" icon="pause-circle" destructive>{{ __('Suspend') }}</x-ui.table.action>
                                </form>
                            @endif

                            @if ($tenant->status->canTransitionTo(\App\Enums\TenantStatus::ACTIVE))
                                <form method="POST" action="{{ route('central.tenants.activate', $tenant) }}">
                                    @csrf
                                    <x-ui.table.action type="submit" icon="play-circle">{{ __('Activate') }}</x-ui.table.action>
                                </form>
                            @endif
                        </x-ui.table.actions>
                    </x-ui.table.row>
                @empty
                    <x-ui.table.row>
                        <x-ui.table.cell colspan="6">
                            <x-ui.empty-state icon="buildings" :title="__('No tenants yet.')" compact />
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforelse
            </x-ui.table>

            <div class="text-sm">
                <x-ui.table.pagination :paginator="$tenants" />
            </div>
    </div>
@endsection
