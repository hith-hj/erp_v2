@extends('layouts.tenant')

@section('title', 'Data sources')

@section('content')
    <h1 class="mb-2 text-xl font-semibold">Operational operational databases</h1>
    <p class="mb-6 text-sm text-slate-500">
        Only databases you have been granted access to are listed. Selecting one changes which operational database
        this session reads and writes.
    </p>

    <div class="overflow-hidden rounded-lg bg-white shadow">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Name</th>
                    <th class="px-4 py-3">Driver</th>
                    <th class="px-4 py-3">Size</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($operationalDatabases as $operationalDatabase)
                    <tr>
                        <td class="px-4 py-3 font-medium">
                            {{ $operationalDatabase->name }}
                            @if ($operationalDatabase->is_default)
                                <span class="ml-1 rounded bg-indigo-100 px-2 py-0.5 text-xs text-indigo-800">default</span>
                            @endif
                            @if ($operationalDatabase->id === $selectedId)
                                <span class="ml-1 rounded bg-emerald-100 px-2 py-0.5 text-xs text-emerald-800">selected</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">{{ $operationalDatabase->driver->value }}</td>
                        <td class="px-4 py-3">{{ number_format($operationalDatabase->size_bytes / 1048576, 2) }} MB</td>
                        <td class="px-4 py-3">{{ $operationalDatabase->status->value }}</td>
                        <td class="px-4 py-3 text-right">
                            <form method="POST" action="{{ route('tenant.operational-databases.select') }}">
                                @csrf
                                <input type="hidden" name="database" value="{{ $operationalDatabase->id }}">
                                <button type="submit"
                                        class="rounded bg-indigo-700 px-3 py-1.5 text-xs font-medium text-white hover:bg-indigo-600">
                                    Select
                                </button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-6 text-center text-slate-500">
                            No operational databases have been granted to you yet.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
