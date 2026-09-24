@extends('layouts.central')

@section('title', $tenant->name)

@section('content')
    <div class="mb-6 flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold">{{ $tenant->name }}</h1>
            <p class="text-sm text-slate-500">
                Status: {{ $tenant->status->value }} · Plan: {{ $plan?->name ?? 'none assigned' }}
            </p>
        </div>

        <div class="flex gap-2 text-sm">
            <a href="{{ route('central.tenants.index') }}"
               class="rounded border border-slate-300 px-3 py-1.5 hover:bg-white">Back</a>
            <a href="{{ route('central.tenants.databases.index', $tenant) }}"
               class="rounded bg-slate-900 px-3 py-1.5 text-white hover:bg-slate-700">Databases</a>

            @if ($tenant->canAuthenticate())
                <form method="POST" action="{{ route('central.tenants.handoff', $tenant) }}">
                    @csrf
                    <button type="submit"
                            class="rounded bg-indigo-600 px-3 py-1.5 text-white hover:bg-indigo-500">
                        Enter tenant
                    </button>
                </form>
            @endif
        </div>
    </div>

    @if (session('error'))
        <div class="mb-4 rounded border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-900">
            {{ session('error') }}
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="rounded-lg bg-white p-6 shadow">
            <h2 class="mb-3 font-semibold">Plan usage</h2>
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between">
                    <dt class="text-slate-500">Operational databases</dt>
                    <dd>
                        {{ $usedDatabaseCount }}
                        @if ($plan)
                            / {{ $plan->max_operational_databases }}
                        @endif
                    </dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500">Storage used</dt>
                    <dd>
                        {{ number_format($usedSizeBytes / 1048576, 2) }} MB
                        @if ($plan)
                            / {{ $plan->max_total_database_size_mb }} MB
                        @endif
                    </dd>
                </div>
            </dl>
        </div>

        <div class="rounded-lg bg-white p-6 shadow">
            <h2 class="mb-3 font-semibold">Domains</h2>
            <ul class="space-y-1 text-sm">
                @forelse ($domains as $domain)
                    <li class="flex items-center justify-between">
                        <span class="font-mono">{{ $domain->domain }}</span>
                        @if ($domain->is_primary)
                            <span class="rounded bg-indigo-100 px-2 py-0.5 text-xs text-indigo-800">primary</span>
                        @endif
                    </li>
                @empty
                    <li class="text-slate-500">No domain registered.</li>
                @endforelse
            </ul>
        </div>

        <div class="rounded-lg bg-white p-6 shadow lg:col-span-2">
            <h2 class="mb-3 font-semibold">Databases</h2>
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-3 py-2">Name</th>
                        <th class="px-3 py-2">Type</th>
                        <th class="px-3 py-2">Driver</th>
                        <th class="px-3 py-2">Status</th>
                        <th class="px-3 py-2">Size</th>
                        <th class="px-3 py-2">Default</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($databases as $database)
                        <tr>
                            <td class="px-3 py-2 font-medium">{{ $database->name }}</td>
                            <td class="px-3 py-2">{{ $database->type->value }}</td>
                            <td class="px-3 py-2">{{ $database->driver->value }}</td>
                            <td class="px-3 py-2">{{ $database->status->value }}</td>
                            <td class="px-3 py-2">{{ number_format($database->size_bytes / 1048576, 2) }} MB</td>
                            <td class="px-3 py-2">{{ $database->is_default ? 'yes' : 'no' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-3 py-6 text-center text-slate-500">No databases.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
