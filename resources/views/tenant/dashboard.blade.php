@extends('layouts.tenant')

@section('title', 'Dashboard')

@section('content')
    <h1 class="mb-6 text-xl font-semibold">{{ $tenant?->name ?? 'Dashboard' }}</h1>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <div class="rounded-lg bg-white p-5 shadow">
            <p class="text-xs uppercase tracking-wide text-slate-500">Primary database</p>
            <p class="mt-1 text-sm font-medium">
                {{ $primaryDatabase?->name ?? 'not provisioned' }}
                @if ($primaryDatabase)
                    <span class="text-slate-500">({{ $primaryDatabase->driver->value }})</span>
                @endif
            </p>
        </div>

        <div class="rounded-lg bg-white p-5 shadow">
            <p class="text-xs uppercase tracking-wide text-slate-500">Accessible operational databases</p>
            <p class="mt-1 text-2xl font-semibold">{{ $accessibleOperationalDatabaseCount }}</p>
        </div>

        <div class="rounded-lg bg-white p-5 shadow">
            <p class="text-xs uppercase tracking-wide text-slate-500">Selected operational database</p>
            <p class="mt-1 font-mono text-sm">{{ $selectedOperationalDatabase?->name ?? 'none selected' }}</p>
        </div>
    </div>

    <div class="mt-6 flex gap-2 text-sm">
        <a href="{{ route('tenant.operational-databases.index') }}"
           class="rounded bg-indigo-700 px-4 py-2 font-medium text-white hover:bg-indigo-600">Choose operational database</a>
        <a href="{{ route('tenant.materials.index') }}"
           class="rounded border border-slate-300 px-4 py-2 font-medium hover:bg-white">Materials</a>
    </div>
@endsection
