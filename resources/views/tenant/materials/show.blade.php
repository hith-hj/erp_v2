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

    <form method="POST" action="{{ route('tenant.materials.destroy', $material) }}" class="mt-4 max-w-lg">
        @csrf
        @method('DELETE')

        <button type="submit"
                class="rounded border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50">
            Delete material
        </button>
    </form>
@endsection
