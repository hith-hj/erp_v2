@extends('layouts.central')

@section('title', 'Central dashboard')

@section('heading', 'Platform overview')

@section('actions')
    <a href="{{ route('central.tenants.index') }}"
       class="inline-flex items-center rounded bg-primary px-4 py-2 font-medium text-white hover:bg-primary/90">
        Manage tenants
    </a>
@endsection

@section('content')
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
            <div class="rounded-lg bg-white dark:bg-slate-900 p-5 shadow">
                <p class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ $card['label'] }}</p>
                <p class="mt-1 text-2xl font-semibold">{{ $card['value'] }}</p>
            </div>
        @endforeach
    </div>
@endsection
