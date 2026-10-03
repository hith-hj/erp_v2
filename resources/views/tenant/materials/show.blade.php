@extends('layouts.tenant')

@section('heading', $material->name)

@section('subtitle')
    In <span class="font-mono">{{ $operationalDatabase?->name ?? 'no operational database' }}</span>
    Material created {{ $material->created_at?->toDateTimeString() }}
@endsection

@section('crumbs')
    <li><a href="{{ route('tenant.materials.index') }}">Materials</a></li>
@endsection

@section('content')
    @php
        // Mirrors `can:materials.update` / `can:materials.delete` on the routes
        // backing these forms, so a read-only user is never shown an action that
        // would be denied on submit.
        $canUpdate = tenant_can('materials.update');
        $canDelete = tenant_can('materials.delete');
    @endphp

    @if ($canUpdate)
        <form method="POST" action="{{ route('tenant.materials.update', $material) }}"
              class="max-w-lg rounded-lg bg-white dark:bg-slate-900 p-6 shadow">
            @csrf
            @method('PUT')

            <div class="space-y-4 text-sm">
                <div>
                    <label for="name" class="mb-1 block font-medium">Name</label>
                    <input id="name" name="name" type="text" value="{{ old('name', $material->name) }}" required
                           class="w-full rounded border border-slate-300 dark:border-slate-600 px-3 py-2">
                </div>

                <div>
                    <label for="description" class="mb-1 block font-medium">Description</label>
                    <textarea id="description" name="description" rows="4"
                              class="w-full rounded border border-slate-300 dark:border-slate-600 px-3 py-2">{{ old('description', $material->description) }}</textarea>
                </div>
            </div>

            <div class="mt-6 flex gap-2">
                <button type="submit"
                        class="rounded bg-primary px-4 py-2 text-sm font-medium text-white hover:bg-primary/70">
                    Save
                </button>
                <a href="{{ route('tenant.materials.index') }}"
                   class="rounded border border-slate-300 dark:border-slate-600 px-4 py-2 text-sm font-medium hover:bg-slate-50 dark:hover:bg-slate-800">Back</a>
            </div>
        </form>
    @else
        {{-- Read-only: the user holds `materials.view` but not `materials.update`. --}}
        <div class="max-w-lg rounded-lg bg-white dark:bg-slate-900 p-6 shadow">
            <dl class="space-y-4 text-sm">
                <div>
                    <dt class="mb-1 font-medium">Name</dt>
                    <dd>{{ $material->name }}</dd>
                </div>

                <div>
                    <dt class="mb-1 font-medium">Description</dt>
                    <dd>{{ $material->description ?: '—' }}</dd>
                </div>
            </dl>

            <div class="mt-6">
                <a href="{{ route('tenant.materials.index') }}"
                   class="rounded border border-slate-300 dark:border-slate-600 px-4 py-2 text-sm font-medium hover:bg-slate-50 dark:hover:bg-slate-800">Back</a>
            </div>
        </div>
    @endif

    @if ($canDelete)
        <form method="POST" action="{{ route('tenant.materials.destroy', $material) }}" class="mt-4 max-w-lg">
            @csrf
            @method('DELETE')

            <button type="submit"
                    class="rounded border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50">
                Delete material
            </button>
        </form>
    @endif
@endsection
