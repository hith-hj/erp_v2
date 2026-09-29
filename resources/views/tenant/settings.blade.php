@extends('layouts.tenant')

@section('heading', 'Settings')

@section('subtitle', 'Tenant preferences and the stored configuration of this workspace.')

@section('content')
    <div class="grid gap-6 lg:grid-cols-3">
        <div class="rounded-lg bg-white dark:bg-slate-900 p-6 shadow lg:col-span-1">
            <h2 class="font-semibold">Appearance</h2>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                The primary colour drives the navigation, buttons and highlights of this
                tenant's layout.
            </p>

            <form method="POST" action="{{ route('tenant.settings.update') }}" class="mt-4 flex flex-wrap items-end gap-3">
                @csrf
                @method('PUT')

                <div>
                    <label for="primary_color" class="mb-1 block text-sm font-medium">Primary colour</label>
                    <input id="primary_color"
                           name="primary_color"
                           type="color"
                           value="{{ old('primary_color', $primaryColor) }}"
                           class="h-10 w-20 cursor-pointer rounded border border-slate-300 dark:border-slate-600 p-1">
                </div>

                <button type="submit"
                        class="rounded bg-primary px-4 py-2 text-sm font-medium text-white hover:bg-primary/90">
                    Save appearance
                </button>
            </form>

            <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">
                Theme, direction and side-nav style are saved per device in this browser.
            </p>
        </div>

        <div class="overflow-hidden rounded-lg bg-white dark:bg-slate-900 shadow lg:col-span-2">
            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700 text-sm text-center">
                <thead class="bg-slate-50 dark:bg-slate-800 text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400 ">
                    <tr>
                        <th class="px-4 py-3">Key</th>
                        <th class="px-4 py-3">Value</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($settings as $setting)
                        <tr>
                            <td class="px-4 py-3 font-mono">{{ $setting->key }}</td>
                            <td class="px-4 py-3">{{ $setting->value }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="2" class="px-4 py-6 text-center text-slate-500 dark:text-slate-400">No settings.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection