@extends('layouts.tenant')

@section('title', 'Settings')

@section('content')
    <h1 class="mb-6 text-xl font-semibold">Settings</h1>

    <div class="overflow-hidden rounded-lg bg-white shadow">
        <table class="min-w-full divide-y divide-slate-200 text-sm">
            <thead class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-4 py-3">Key</th>
                    <th class="px-4 py-3">Value</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($settings as $setting)
                    <tr>
                        <td class="px-4 py-3 font-mono">{{ $setting->key }}</td>
                        <td class="px-4 py-3">{{ $setting->value }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="2" class="px-4 py-6 text-center text-slate-500">No settings.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
