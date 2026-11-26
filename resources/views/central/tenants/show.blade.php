@extends('layouts.central')

@php
    $statusTone = match ($tenant->status->value) {
        'active' => 'success',
        'suspended' => 'warning',
        'failed' => 'danger',
        default => 'neutral',
    };
@endphp

@section('title', $tenant->name)
@section('heading', $tenant->name)

@section('crumbs')
    <li><a href="{{ route('central.tenants.index') }}">{{ __('Tenants') }}</a></li>
@endsection

@section('actions')
    <x-ui.button :href="route('central.tenants.admins.index', $tenant)" variant="secondary">{{ __('Tenant administrators') }}</x-ui.button>
    <x-ui.button :href="route('central.tenants.index')" variant="secondary" icon="arrow-left">{{ __('Back') }}</x-ui.button>

    <x-ui.button :href="route('central.tenants.databases.index', $tenant)" variant="secondary" icon="hdd-stack">{{ __('Databases') }}</x-ui.button>

    <x-ui.button :href="route('central.subscriptions.show', $tenant)" icon="credit-card">{{ __('Subscription') }}</x-ui.button>

    @if ($tenant->canAuthenticate())
        <form method="POST" action="{{ route('central.tenants.handoff', $tenant) }}" target="_blank">
            @csrf
            <x-ui.button type="submit" icon="box-arrow-in-right">{{ __('Enter tenant') }}</x-ui.button>
        </form>
    @endif

    {{--
        The lifecycle switch, offered only where the transition is legal — a
        deleted or mid-deletion tenant gets neither button, because
        `transitionsFrom()` allows nothing from those states.
    --}}
    @if ($tenant->status->canTransitionTo(\App\Enums\TenantStatus::SUSPENDED))
        <form method="POST" action="{{ route('central.tenants.suspend', $tenant) }}"
              data-confirm="{{ __('Suspend :name? Workspace sign-in will be blocked. The subscription term will continue.', ['name' => $tenant->name]) }}">
            @csrf
            <x-ui.button type="submit" variant="outline-danger" icon="pause-circle">{{ __('Suspend') }}</x-ui.button>
        </form>
    @endif

    @if ($tenant->status->canTransitionTo(\App\Enums\TenantStatus::ACTIVE))
        <form method="POST" action="{{ route('central.tenants.activate', $tenant) }}">
            @csrf
            <x-ui.button type="submit" variant="secondary" icon="play-circle">{{ __('Activate') }}</x-ui.button>
        </form>
    @endif
@endsection

@section('content')
    <x-ui.card class="mb-4">
        <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div><dt class="text-sm text-slate-500">{{ __('Status') }}</dt><dd><x-ui.badge :tone="$statusTone">{{ __($tenant->status->value) }}</x-ui.badge></dd></div>
            <div><dt class="text-sm text-slate-500">{{ __('Plan') }}</dt><dd>{{ $plan?->name ?? __('No plan assigned') }}</dd></div>
            <div><dt class="text-sm text-slate-500">{{ __('Subscription') }}</dt><dd>{{ $subscription ? __($subscription->status->value) : '—' }} @if ($subscription?->ends_at) · <bdi>{{ $subscription->ends_at->toDateString() }}</bdi>@endif</dd></div>
            <div><dt class="text-sm text-slate-500">{{ __('Operational databases') }}</dt><dd><bdi>{{ $usedDatabaseCount }}@if ($maxOperationalDatabases !== null) / {{ $maxOperationalDatabases }}@endif</bdi></dd></div>
        </dl>
    </x-ui.card>
    @if ($subscription !== null)
        <x-ui.card class="mb-6" :title="__('App access')">
            <form method="POST" action="{{ route('central.tenants.app-features', $tenant) }}" class="space-y-4">
                @csrf @method('PATCH')
                <div class="grid gap-4 sm:grid-cols-3">
                    @foreach (\App\Enums\AppChannel::cases() as $app)
                        @php
                            $decision = $subscription->feature_overrides_json[$app->feature()] ?? null;
                            $decision = is_array($decision) ? ($decision['enabled'] ?? null) : $decision;
                        @endphp
                        <x-ui.select :name="'app_features['.$app->value.']'" :label="__($app->label())"
                            :value="(old('app_features') ?? [])[$app->value] ?? ($decision === null ? null : (int) $decision)"
                            :placeholder="__('Use plan default')" :options="['1' => __('Grant'), '0' => __('Revoke')]" />
                    @endforeach
                </div>
                <x-ui.button type="submit">{{ __('Save') }}</x-ui.button>
            </form>
        </x-ui.card>
    @endif
    <x-ui.card class="mb-6" :title="__('tenant-driver.title')">
        <form method="POST" action="{{ route('central.tenants.operational-driver', $tenant) }}" class="space-y-4">
            @csrf
            @method('PATCH')
            <x-ui.select name="operational_database_driver" :label="__('tenant-driver.label')" :selected="old('operational_database_driver', $tenant->operational_database_driver->value)" :options="['sqlite' => 'SQLite', 'mysql' => 'MySQL']" />
            <p class="text-sm text-slate-600 dark:text-slate-400">{{ __('tenant-driver.help') }}</p>
            <x-ui.button type="submit">{{ __('Save') }}</x-ui.button>
        </form>
    </x-ui.card>
    <div class="grid gap-6 lg:grid-cols-2">
        <x-ui.card body-class="space-y-4" :title="__('Plan usage')" :subtitle="__('Against the plan this tenant is subscribed to.')">
            <dl class="space-y-4 text-sm">
                <div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500 dark:text-slate-400">{{ __('Operational databases') }}</dt>
                        <dd class="tabular-nums">
                            {{ $usedDatabaseCount }}@if ($maxOperationalDatabases !== null) / {{ $maxOperationalDatabases }}@endif
                        </dd>
                    </div>

                    {{-- No bar without a cap: an unbounded plan would otherwise
                         render as "100% used", which is the opposite of true. --}}
                    @if ($maxOperationalDatabases !== null)
                        <x-ui.progress class="mt-1" :value="$usedDatabaseCount" :max="$maxOperationalDatabases" :show-value="false" />
                    @endif
                </div>

                <div>
                    <div class="flex justify-between">
                        <dt class="text-slate-500 dark:text-slate-400">{{ __('Storage used') }}</dt>
                        <dd class="tabular-nums">
                            {{ number_format($usedSizeBytes / 1048576, 3) }} MB
                            @if ($maxTotalSizeMb !== null)
                                / {{ $maxTotalSizeMb }} MB
                            @endif
                        </dd>
                    </div>

                    @if ($maxTotalSizeMb !== null)
                        <x-ui.progress class="mt-1" :value="$usedSizeBytes / 1048576" :max="$maxTotalSizeMb" :show-value="false" />
                    @endif
                </div>
            </dl>
        </x-ui.card>

        <x-ui.card body-class="space-y-4" :title="__('Domains')">
            <ul class="space-y-1 text-sm">
                @forelse ($domains as $domain)
                    <li class="flex items-center justify-between gap-3">
                        <span class="min-w-0 break-all font-mono" dir="ltr">{{ $domain->domain }}</span>
                        @if ($domain->is_primary)
                            <x-ui.badge tone="primary">{{ __('primary') }}</x-ui.badge>
                        @endif
                    </li>
                @empty
                    <li class="text-slate-500 dark:text-slate-400">{{ __('No domain registered.') }}</li>
                @endforelse
            </ul>
        </x-ui.card>

        <div class="lg:col-span-2">
            <x-ui.table>
                <x-slot:head>
                    <tr>
                        <x-ui.table.heading>{{ __('Name') }}</x-ui.table.heading>
                        <x-ui.table.heading>{{ __('Type') }}</x-ui.table.heading>
                        <x-ui.table.heading>{{ __('Driver') }}</x-ui.table.heading>
                        <x-ui.table.heading>{{ __('Status') }}</x-ui.table.heading>
                        <x-ui.table.heading align="end">{{ __('Size') }}</x-ui.table.heading>
                        <x-ui.table.heading>{{ __('Default') }}</x-ui.table.heading>
                        <x-ui.table.heading>{{ __('tenant-driver.migration') }}</x-ui.table.heading>
                    </tr>
                </x-slot:head>

                @forelse ($databases as $database)
                    <x-ui.table.row>
                        <x-ui.table.cell class="font-medium">{{ $database->name }}</x-ui.table.cell>
                        <x-ui.table.cell>{{ __($database->type->value) }}</x-ui.table.cell>
                        <x-ui.table.cell>{{ $database->driver->value }}</x-ui.table.cell>

                        <x-ui.table.cell>
                            <x-ui.badge :tone="$database->status->value === 'active' ? 'success' : 'warning'">
                                {{ __($database->status->value) }}
                            </x-ui.badge>
                        </x-ui.table.cell>

                        <x-ui.table.cell numeric>{{ number_format($database->size_bytes / 1048576, 3) }} MB</x-ui.table.cell>

                        <x-ui.table.cell>
                            @if ($database->is_default)
                                <x-ui.badge tone="info">{{ __('yes') }}</x-ui.badge>
                            @else
                                <span class="text-slate-500 dark:text-slate-400">{{ __('no') }}</span>
                            @endif
                        </x-ui.table.cell>
                        <x-ui.table.cell>@include('central.tenants._database-migration')</x-ui.table.cell>
                    </x-ui.table.row>
                @empty
                    <x-ui.table.row>
                        <x-ui.table.cell colspan="7">
                            <x-ui.empty-state icon="hdd-stack" :title="__('No databases.')" compact />
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforelse
            </x-ui.table>
        </div>
    </div>
@endsection
