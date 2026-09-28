@extends('layouts.tenant')

@section('title', 'Materials')

@section('content')
    <div class="mb-6 flex items-center justify-between">
        <div>
            <h1 class="text-xl font-semibold">Materials</h1>
            <p class="text-sm text-slate-500">
                Data source: <span class="font-mono">{{ $operationalDatabase?->name ?? 'none' }}</span>
            </p>
        </div>

        <a href="{{ route('tenant.materials.create') }}"
           class="rounded bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-600">
            New material
        </a>
    </div>

    <div class="overflow-hidden rounded-lg bg-white shadow">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Name</th>
                    <th class="px-4 py-3">Description</th>
                    <th class="px-4 py-3">Created</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($materials as $material)
                    <tr>
                        <td class="px-4 py-3 font-medium">{{ $material->name }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $material->description }}</td>
                        <td class="px-4 py-3 text-slate-500">{{ $material->created_at?->toDateString() }}</td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('tenant.materials.show', $material) }}"
                               class="text-indigo-600 hover:underline">Open</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-4 py-6 text-center text-slate-500">No materials yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div class="border-t border-slate-100 px-4 py-3 text-sm">
            {{ $materials->links() }}
        </div>
    </div>
@endsection
