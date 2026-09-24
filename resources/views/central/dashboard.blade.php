@extends('layouts.central')

@section('title', 'Central dashboard')

@section('content')
    <h1 class="mb-6 text-xl font-semibold">Platform overview</h1>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @php
            $cards = [
                ['label' => 'Tenants', 'value' => $tenantCount],
                ['label' => 'Active tenants', 'value' => $activeTenantCount],
                ['label' => 'Plans', 'value' => $planCount],
                ['label' => 'Databases', 'value' => $databaseCount],
                ['label' => 'Active databases', 'value' => $activeDatabaseCount],
                ['label' => 'Storage used', 'value' => number_format($totalSizeBytes / 1048576, 2).' MB'],
            ];
        @endphp

        @foreach ($cards as $card)
            <div class="rounded-lg bg-white p-5 shadow">
                <p class="text-xs uppercase tracking-wide text-slate-500">{{ $card['label'] }}</p>
                <p class="mt-1 text-2xl font-semibold">{{ $card['value'] }}</p>
            </div>
        @endforeach
    </div>

    <div class="mt-6">
        <a href="{{ route('central.tenants.index') }}"
           class="inline-block rounded bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-700">
            Manage tenants
        </a>
    </div>
@endsection
