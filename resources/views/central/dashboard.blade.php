@extends('layouts.central')

@section('title', __('Central dashboard'))

@section('heading', __('Platform overview'))

@section('actions')
    <x-ui.button :href="route('central.tenants.index')">{{ __('Manage tenants') }}</x-ui.button>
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
            <x-ui.card>
                <p class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ $card['label'] }}</p>
                <p class="mt-1 text-2xl font-semibold">{{ $card['value'] }}</p>
            </x-ui.card>
        @endforeach
    </div>
@endsection
