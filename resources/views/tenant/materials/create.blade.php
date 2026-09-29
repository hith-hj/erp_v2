@extends('layouts.tenant')

@section('heading', 'New material')

@section('subtitle')
    Created in <span class="font-mono">{{ $operationalDatabase?->name ?? 'no operational database' }}</span>.
@endsection

@section('crumbs')
    <li><a href="{{ route('tenant.materials.index') }}">Materials</a></li>
@endsection

@section('content')
    <form method="POST" action="{{ route('tenant.materials.store') }}" class="max-w-lg rounded-lg bg-white dark:bg-slate-900 p-6 shadow">
        @csrf

        <div class="space-y-4 text-sm">
            <div>
                <label for="name" class="mb-1 block font-medium">Name</label>
                <input id="name" name="name" type="text" value="{{ old('name') }}" required
                       class="w-full rounded border border-slate-300 dark:border-slate-600 px-3 py-2">
            </div>

            <div>
                <label for="description" class="mb-1 block font-medium">Description</label>
                <textarea id="description" name="description" rows="4"
                          class="w-full rounded border border-slate-300 dark:border-slate-600 px-3 py-2">{{ old('description') }}</textarea>
            </div>
        </div>

        <div class="mt-6 flex gap-2">
            <button type="submit"
                    class="rounded bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-600">
                Create
            </button>
            <a href="{{ route('tenant.materials.index') }}"
               class="rounded border border-slate-300 dark:border-slate-600 px-4 py-2 text-sm font-medium hover:bg-slate-50 dark:hover:bg-slate-800">Cancel</a>
        </div>
    </form>
@endsection
