@extends('layouts.central')

@section('title', __('Central dashboard'))

@section('heading', __('Platform overview'))
@section('subtitle', __('Manage workspaces, subscriptions, and operational databases.'))

@section('actions')
    <x-ui.button :href="route('central.plans.index')" variant="secondary" icon="card-checklist">{{ __('Plans') }}</x-ui.button>
    <x-ui.button :href="route('central.tenants.index')" icon="buildings">{{ __('Manage tenants') }}</x-ui.button>
@endsection

@section('content')
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @php
            $cards = [
                ['label' => 'Tenants', 'value' => $tenantCount, 'icon' => 'buildings'],
                ['label' => 'Active tenants', 'value' => $activeTenantCount, 'icon' => 'building-check'],
                ['label' => 'Plans', 'value' => $planCount, 'icon' => 'card-checklist'],
                ['label' => 'Databases', 'value' => $databaseCount, 'icon' => 'database'],
                ['label' => 'Active databases', 'value' => $activeDatabaseCount, 'icon' => 'database-check'],
                ['label' => 'Storage used', 'value' => number_format($totalSizeBytes / 1048576, 3).' MB', 'icon' => 'hdd-stack'],
            ];
        @endphp

        @foreach ($cards as $card)
            <x-ui.card>
                <div class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-sm text-slate-500 dark:text-slate-400">{{ __($card['label']) }}</p>
                        <p class="mt-3 break-words text-3xl font-semibold tabular-nums tracking-tight">{{ $card['value'] }}</p>
                    </div>
                    <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-primary/10 text-lg text-primary dark:text-indigo-300" aria-hidden="true">
                        <i class="bi bi-{{ $card['icon'] }}"></i>
                    </span>
                </div>
            </x-ui.card>
        @endforeach
    </div>
@endsection
