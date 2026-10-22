@extends('layouts.central')

@section('title', __('Feature catalogue'))
@section('heading', __('Feature catalogue'))

@section('subtitle', __('Manage the features available in subscription plans.'))

@section('actions')
    <x-ui.button :href="route('central.features.create')" icon="plus-lg">{{ __('New feature') }}</x-ui.button>
@endsection

@section('content')
    <div class="space-y-4">
    <x-ui.table.toolbar />
    <x-ui.table>
        <x-slot:head>
            <tr>
                <x-ui.table.heading sort="key" default-sort="key">{{ __('Key') }}</x-ui.table.heading>
                <x-ui.table.heading sort="name" default-sort="key">{{ __('Name') }}</x-ui.table.heading>
                <x-ui.table.heading sort="type" default-sort="key">{{ __('Type') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Description') }}</x-ui.table.heading>
                <x-ui.table.heading align="end">{{ __('Actions') }}</x-ui.table.heading>
            </tr>
        </x-slot:head>

        @forelse ($features as $feature)
            <x-ui.table.row>
                <x-ui.table.cell class="font-mono text-xs break-all">{{ $feature->key }}</x-ui.table.cell>
                <x-ui.table.cell class="font-medium">{{ $feature->name }}</x-ui.table.cell>
                <x-ui.table.cell>
                    <x-ui.badge tone="info">{{ $feature->type }}</x-ui.badge>
                </x-ui.table.cell>
                <x-ui.table.cell muted class="min-w-48 max-w-md break-words">{{ $feature->description ?: '—' }}</x-ui.table.cell>

                <x-ui.table.actions>
                    <x-ui.table.action :href="route('central.features.edit', $feature)" icon="pencil">{{ __('Edit') }}</x-ui.table.action>

                    <form method="POST" action="{{ route('central.features.destroy', $feature) }}"
                          data-confirm="{{ __('Remove :name from the catalogue? Existing grants keep working.', ['name' => $feature->key]) }}">
                        @csrf
                        @method('DELETE')
                        <x-ui.table.action type="submit" icon="trash" destructive>{{ __('Delete') }}</x-ui.table.action>
                    </form>
                </x-ui.table.actions>
            </x-ui.table.row>
        @empty
            <x-ui.table.row>
                <x-ui.table.cell colspan="5">
                    <x-ui.empty-state icon="puzzle" :title="__('No features defined yet.')">
                        {{ __('Define what a plan may grant, then a template can decide whether to grant it.') }}
                        <x-slot:action>
                            <x-ui.button :href="route('central.features.create')" icon="plus-lg" size="sm">{{ __('New feature') }}</x-ui.button>
                        </x-slot:action>
                    </x-ui.empty-state>
                </x-ui.table.cell>
            </x-ui.table.row>
        @endforelse
    </x-ui.table>
    <x-ui.table.pagination :paginator="$features" />
    </div>
@endsection
