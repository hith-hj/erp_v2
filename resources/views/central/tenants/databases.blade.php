@extends('layouts.central')

@section('heading', $tenant->name.'operational databases')

@section('subtitle', "Registry rows for this tenant's primary and operational databases.")

@section('crumbs')
    <li><a href="{{ route('central.tenants.index') }}">Tenants</a></li>
    <li><a href="{{ route('central.tenants.show', $tenant) }}">{{ $tenant->name }}</a></li>
@endsection

@section('actions')
    <a href="{{ route('central.tenants.show', $tenant) }}"
       class="rounded border border-slate-300 dark:border-slate-600 px-3 py-1.5 text-sm hover:bg-white dark:hover:bg-slate-800">Back</a>
@endsection

@section('content')
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="overflow-hidden rounded-lg bg-white dark:bg-slate-900 shadow lg:col-span-2">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700 text-sm">
                <thead class="bg-slate-50 dark:bg-slate-800 text-start text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">
                    <tr>
                        <th class="px-4 py-3">Name</th>
                        <th class="px-4 py-3">Type</th>
                        <th class="px-4 py-3">Driver</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3">Size</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($databases as $database)
                        <tr>
                            <td class="px-4 py-3 font-medium">
                                {{ $database->name }}
                                @if ($database->is_default)
                                    <span class="ms-1 rounded bg-indigo-100 px-2 py-0.5 text-xs text-indigo-800">default</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">{{ $database->type->value }}</td>
                            <td class="px-4 py-3">{{ $database->driver->value }}</td>
                            <td class="px-4 py-3">{{ $database->status->value }}</td>
                            <td class="px-4 py-3">{{ number_format($database->size_bytes / 1048576, 2) }} MB</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-6 text-center text-slate-500 dark:text-slate-400">No databases.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="rounded-lg bg-white dark:bg-slate-900 p-6 shadow">
            <h2 class="mb-4 font-semibold">Add operational database</h2>

            <form method="POST" action="{{ route('central.tenants.databases.store', $tenant) }}" class="space-y-3 text-sm">
                @csrf

                <div>
                    <label for="name" class="mb-1 block font-medium">Name</label>
                    <input id="name" name="name" type="text" value="{{ old('name') }}" placeholder="germany"
                           class="w-full rounded border border-slate-300 dark:border-slate-600 px-3 py-2">
                </div>

                <div>
                    <label for="driver" class="mb-1 block font-medium">Driver</label>
                    <select id="driver" name="driver" class="w-full rounded border border-slate-300 dark:border-slate-600 px-3 py-2">
                        <option value="sqlite" @selected(old('driver') === 'sqlite')>sqlite</option>
                        <option value="mysql" @selected(old('driver') === 'mysql')>mysql</option>
                    </select>
                </div>

                <label class="flex items-center gap-2">
                    <input type="checkbox" name="is_default" value="1" class="rounded border-slate-300 dark:border-slate-600">
                    Make default
                </label>

                <button type="submit"
                        class="w-full rounded bg-slate-900 dark:bg-slate-700 px-4 py-2 font-medium text-white hover:bg-slate-700">
                    Provision database
                </button>
            </form>
        </div>
    </div>
@endsection
