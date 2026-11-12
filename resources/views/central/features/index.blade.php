@extends('layouts.central')

@section('title', __('Feature catalogue'))
@section('heading', __('Feature catalogue'))
@section('subtitle', __('Features are defined in code. Grant or deny them through plans and tenant subscriptions.'))

@section('content')
    <x-ui.table>
        <x-slot:head>
            <tr>
                <x-ui.table.heading>{{ __('Key') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Name') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Description') }}</x-ui.table.heading>
            </tr>
        </x-slot:head>
        @forelse ($features as $key => $feature)
            <tr>
                <x-ui.table.cell><code>{{ $key }}</code></x-ui.table.cell>
                <x-ui.table.cell>{{ __($feature['name']) }}</x-ui.table.cell>
                <x-ui.table.cell>{{ __($feature['description']) }}</x-ui.table.cell>
            </tr>
        @empty
            <tr><x-ui.table.cell colspan="3">{{ __('No features are defined yet, so there is nothing to grant.') }}</x-ui.table.cell></tr>
        @endforelse
    </x-ui.table>
@endsection
