@extends('layouts.tenant')

@section('title', __('Dashboard'))

@section('heading', $tenant?->name ?? 'Dashboard')

@section('actions')
    <x-ui.button :href="route('tenant.operational-databases.index')">{{ __('Choose operational database') }}</x-ui.button>

    {{-- Mirrors the side-nav: shown only when the user can open the materials
         list, i.e. holds `materials.view` (which any write verb implies). --}}
    @if (tenant_can('materials.view'))
        <x-ui.button :href="route('tenant.materials.index')" variant="secondary">{{ __('Materials') }}</x-ui.button>
    @endif
@endsection

@section('content')
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <x-ui.card>
            <p class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('Primary database') }}</p>
            <p class="mt-1 text-sm font-medium">
                {{ $primaryDatabase?->name ?? 'not provisioned' }}
                @if ($primaryDatabase)
                    <span class="text-slate-500 dark:text-slate-400">({{ $primaryDatabase->driver->value }})</span>
                @endif
            </p>
        </x-ui.card>

        <x-ui.card>
            <p class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('Accessible operational databases') }}</p>
            <p class="mt-1 text-2xl font-semibold">{{ $accessibleOperationalDatabaseCount }}</p>
        </x-ui.card>

        <x-ui.card>
            <p class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('Selected operational database') }}</p>
            <p class="mt-1 font-mono text-sm">{{ $selectedOperationalDatabase?->name ?? 'none selected' }}</p>
        </x-ui.card>
    </div>
@endsection
