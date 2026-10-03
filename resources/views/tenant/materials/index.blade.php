@extends('layouts.tenant')

@section('title', 'Materials')

@section('heading', 'Materials')

@section('subtitle')
    Database: <span class="font-mono">{{ $operationalDatabase?->name ?? 'none' }}</span>
@endsection

@section('actions')
    {{-- Matches `can:materials.create` on the create/store routes, so the button
         is never offered to a user who would be denied the screen. --}}
    @if (tenant_can('materials.create'))
        <a href="{{ route('tenant.materials.create') }}"
           class="rounded bg-primary px-2 py-2 text-sm font-medium text-white hover:bg-primary/90">
            New material
        </a>
    @endif
@endsection

@section('content')
    <div class="overflow-hidden rounded-lg bg-white dark:bg-slate-900 shadow">
        <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700 text-sm text-center">
            <thead class="bg-slate-50 dark:bg-slate-800 text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">
                <tr>
                    <th class="px-4 py-3">Name</th>
                    <th class="px-4 py-3">Description</th>
                    <th class="px-4 py-3">Created</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($materials as $material)
                    <tr>
                        <td class="px-4 py-3 font-medium">{{ $material->name }}</td>
                        <td class="px-4 py-3 text-slate-600 dark:text-slate-300">{{ $material->description }}</td>
                        <td class="px-4 py-3 text-slate-500 dark:text-slate-400">{{ $material->created_at?->toDateString() }}</td>
                        <td class="px-4 py-3 text-end">
                            <a href="{{ route('tenant.materials.show', $material) }}"
                               class="text-primary/70 hover:underline">
                            <i class="bi bi-eye"></i>
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-4 py-6 text-center text-slate-500 dark:text-slate-400">No materials yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div class="border-t border-slate-100 dark:border-slate-800 px-4 py-3 text-sm">
            {{ $materials->links() }}
        </div>
    </div>
@endsection
