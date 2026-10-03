@extends('layouts.tenant')

@section('title', 'Dashboard')

@section('heading', $tenant?->name ?? 'Dashboard')

@section('actions')
    <a href="{{ route('tenant.operational-databases.index') }}"
       class="rounded bg-primary px-4 py-2 text-sm font-medium text-white hover:bg-primary/90">
        Choose operational database
    </a>
    {{-- Mirrors the side-nav: shown only when the user can open the materials
         list, i.e. holds `materials.view` (which any write verb implies). --}}
    @if (tenant_can('materials.view'))
        <a href="{{ route('tenant.materials.index') }}"
           class="rounded border border-slate-300 dark:border-slate-600 px-4 py-2 text-sm font-medium hover:bg-white dark:hover:bg-slate-800">
            Materials
        </a>
    @endif
@endsection

@section('content')
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <div class="rounded-lg bg-white dark:bg-slate-900 p-5 shadow">
            <p class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">Primary database</p>
            <p class="mt-1 text-sm font-medium">
                {{ $primaryDatabase?->name ?? 'not provisioned' }}
                @if ($primaryDatabase)
                    <span class="text-slate-500 dark:text-slate-400">({{ $primaryDatabase->driver->value }})</span>
                @endif
            </p>
        </div>

        <div class="rounded-lg bg-white dark:bg-slate-900 p-5 shadow">
            <p class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">Accessible operational databases</p>
            <p class="mt-1 text-2xl font-semibold">{{ $accessibleOperationalDatabaseCount }}</p>
        </div>

        <div class="rounded-lg bg-white dark:bg-slate-900 p-5 shadow">
            <p class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">Selected operational database</p>
            <p class="mt-1 font-mono text-sm">{{ $selectedOperationalDatabase?->name ?? 'none selected' }}</p>
        </div>
    </div>
@endsection
