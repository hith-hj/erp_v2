@extends('layouts.central')

@section('heading', 'Feature catalogue')

@section('subtitle', 'What a plan is allowed to grant. Grants reference a feature by its key, so a catalogue entry can be removed without breaking a live subscription.')

@section('actions')
    <x-ui.button :href="route('central.features.create')" icon="plus-lg">New feature</x-ui.button>
@endsection

@section('content')
    <x-ui.table>
        <x-slot:head>
            <tr>
                <x-ui.table.heading>Key</x-ui.table.heading>
                <x-ui.table.heading>Name</x-ui.table.heading>
                <x-ui.table.heading>Type</x-ui.table.heading>
                <x-ui.table.heading>Description</x-ui.table.heading>
                <x-ui.table.heading><span class="sr-only">Actions</span></x-ui.table.heading>
            </tr>
        </x-slot:head>

        @forelse ($features as $feature)
            <x-ui.table.row>
                <x-ui.table.cell class="font-mono text-xs">{{ $feature->key }}</x-ui.table.cell>
                <x-ui.table.cell class="font-medium">{{ $feature->name }}</x-ui.table.cell>
                <x-ui.table.cell>
                    <x-ui.badge tone="info">{{ $feature->type }}</x-ui.badge>
                </x-ui.table.cell>
                <x-ui.table.cell muted>{{ $feature->description }}</x-ui.table.cell>

                <x-ui.table.cell class="text-end">
                    <x-ui.button :href="route('central.features.edit', $feature)" variant="ghost" size="sm" icon="pencil">
                        Edit
                    </x-ui.button>

                    <form method="POST" action="{{ route('central.features.destroy', $feature) }}"
                          class="inline-block ms-1"
                          onsubmit="return confirm('Remove {{ $feature->key }} from the catalogue? Existing grants keep working.');">
                        @csrf
                        @method('DELETE')
                        <x-ui.button type="submit" variant="ghost" size="sm">Delete</x-ui.button>
                    </form>
                </x-ui.table.cell>
            </x-ui.table.row>
        @empty
            <x-ui.table.row>
                <x-ui.table.cell colspan="5">
                    <x-ui.empty-state icon="puzzle" title="No features defined yet.">
                        Define what a plan may grant, then a template can decide
                        whether to grant it.
                        <x-slot:action>
                            <x-ui.button :href="route('central.features.create')" icon="plus-lg" size="sm">
                                New feature
                            </x-ui.button>
                        </x-slot:action>
                    </x-ui.empty-state>
                </x-ui.table.cell>
            </x-ui.table.row>
        @endforelse
    </x-ui.table>
@endsection