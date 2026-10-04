@extends('layouts.tenant')

@section('title', 'Materials')

@section('heading', 'Materials')

@section('subtitle')
    Database: <span class="font-mono">{{ $operationalDatabase?->name ?? 'none' }}</span>
@endsection

@section('actions')
    {{-- Matches `can:materials.create` on the create/store routes, so the button
         is never offered to a user who would be denied the screen. --}}
    @if (tenant_can('materials.create'))
        <x-ui.button :href="route('tenant.materials.create')" icon="plus-lg">New material</x-ui.button>
    @endif
@endsection

@section('content')
    <div class="space-y-3">
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <x-ui.table.heading>Name</x-ui.table.heading>
                    <x-ui.table.heading>Description</x-ui.table.heading>
                    <x-ui.table.heading>Created</x-ui.table.heading>
                    <x-ui.table.heading><span class="sr-only">Actions</span></x-ui.table.heading>
                </tr>
            </x-slot:head>

            @forelse ($materials as $material)
                <x-ui.table.row>
                    <x-ui.table.cell class="font-medium">{{ $material->name }}</x-ui.table.cell>
                    <x-ui.table.cell muted>{{ $material->description }}</x-ui.table.cell>
                    <x-ui.table.cell muted>{{ $material->created_at?->toDateString() }}</x-ui.table.cell>
                    <x-ui.table.cell class="text-end">
                        <x-ui.button :href="route('tenant.materials.show', $material)"
                                     variant="ghost" size="sm" icon="eye">
                            View
                        </x-ui.button>
                    </x-ui.table.cell>
                </x-ui.table.row>
            @empty
                <x-ui.table.row>
                    <x-ui.table.cell colspan="4">
                        <x-ui.empty-state
                            icon="box-seam"
                            title="No materials yet."
                            compact
                        >
                            <x-slot:action>
                                @if (tenant_can('materials.create'))
                                    <x-ui.button :href="route('tenant.materials.create')" icon="plus-lg" size="sm">
                                        New material
                                    </x-ui.button>
                                @endif
                            </x-slot:action>
                        </x-ui.empty-state>
                    </x-ui.table.cell>
                </x-ui.table.row>
            @endforelse
        </x-ui.table>

        <div class="text-sm">{{ $materials->links() }}</div>
    </div>
@endsection
