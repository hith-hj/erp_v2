@extends('layouts.central')

@section('heading', $tenant->name)

@section('subtitle', 'Status: '.$tenant->status->value.' ط·آ¢ط¢آ· Plan: '.($plan?->name ?? 'none assigned'))

@section('crumbs')
    <li><a href="{{ route('central.tenants.index') }}">Tenants</a></li>
@endsection

@section('actions')
    <a href="{{ route('central.tenants.index') }}"
       class="rounded border border-slate-300 dark:border-slate-600 px-3 py-1.5 hover:bg-white dark:hover:bg-slate-800">Back</a>
    <a href="{{ route('central.tenants.databases.index', $tenant) }}"
       class="rounded bg-slate-900 dark:bg-slate-700 px-3 py-1.5 text-white hover:bg-slate-700">Databases</a>

    @if ($tenant->canAuthenticate())
        <form method="POST" action="{{ route('central.tenants.handoff', $tenant) }}">
            @csrf
            <button type="submit"
                    class="rounded bg-primary px-3 py-1.5 text-white hover:bg-primary/90">
                Enter tenant
            </button>
        </form>
    @endif
@endsection

@section('content')
    <div class="grid gap-6 lg:grid-cols-2">
        <div class="rounded-lg bg-white dark:bg-slate-900 p-6 shadow">
            <h2 class="mb-3 font-semibold">Plan usage</h2>
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between">
                    <dt class="text-slate-500 dark:text-slate-400">Operational databases</dt>
                    <dd>
                        {{ $usedDatabaseCount }}
                        @if ($maxOperationalDatabases !== null)
                            / {{ $maxOperationalDatabases }}
                        @endif
                    </dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500 dark:text-slate-400">Storage used</dt>
                    <dd>
                        {{ number_format($usedSizeBytes / 1048576, 2) }} MB
                        @if ($maxTotalSizeMb !== null)
                            / {{ $maxTotalSizeMb }} MB
                        @endif
                    </dd>
                </div>
            </dl>
        </div>

        <div class="rounded-lg bg-white dark:bg-slate-900 p-6 shadow">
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
                    <li class="text-slate-500 dark:text-slate-400">No domain registered.</li>
                @endforelse
            </ul>
        </div>

        <div class="rounded-lg bg-white dark:bg-slate-900 p-6 shadow lg:col-span-2">
            <h2 class="mb-3 font-semibold">Databases</h2>
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700 text-sm">
                <thead class="bg-slate-50 dark:bg-slate-800 text-start text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="px-3 py-2">Name</th>
                        <th class="px-3 py-2">Type</th>
                        <th class="px-3 py-2">Driver</th>
                        <th class="px-3 py-2">Status</th>
                        <th class="px-3 py-2">Size</th>
                        <th class="px-3 py-2">Default</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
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
                            <td colspan="6" class="px-3 py-6 text-center text-slate-500 dark:text-slate-400">No databases.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
