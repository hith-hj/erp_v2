@extends('layouts.tenant')

@section('title', __('Materials'))

@section('heading', __('Materials'))

@section('subtitle')
    {{ __('Database') }}: <span class="font-mono">{{ $operationalDatabase?->name ?? __('none') }}</span>
@endsection

@section('actions')
    <x-ui.catalogue-export resource="materials" />
    {{-- Matches `can:materials.create` on the create/store routes, so the button
         is never offered to a user who would be denied the screen. --}}
    @if (tenant_can('materials.create'))
        <x-ui.button :href="route('tenant.materials.create', $treeView ? ['view' => 'tree'] : [])" icon="plus-lg">{{ __('New material') }}</x-ui.button>
    @endif
@endsection

@section('content')
    <div class="space-y-5">
        <x-ui.resource-header :title="__('Materials')" :description="__('Your material catalogue, quantity units and production classifications.')" icon="boxes" :eyebrow="__('Operations')"><x-ui.badge tone="neutral">{{ number_format($treeView ? $materialCount : $materials->total()) }} {{ __('Materials') }}</x-ui.badge></x-ui.resource-header>
        @php($searchParams = request()->only('search', 'book_id'))
        <x-ui.section-tabs :items="[
            ['label' => __('List'), 'icon' => 'list-ul', 'url' => route('tenant.materials.index', $searchParams), 'active' => ! $treeView],
            ['label' => __('Tree'), 'icon' => 'diagram-3', 'url' => route('tenant.materials.index', ['view' => 'tree'] + $searchParams), 'active' => $treeView],
        ]" />
        @if ($materialBooks->isNotEmpty())
            <form method="GET" class="flex flex-wrap items-end gap-3">
                <input type="hidden" name="view" value="{{ $treeView ? 'tree' : 'list' }}">
                @if (request('search'))<input type="hidden" name="search" value="{{ request('search') }}">@endif
                <div class="min-w-48"><x-ui.select name="book_id" :label="__('Material book')" :options="$materialBooks" :value="request('book_id')" :placeholder="__('All')" /></div>
                <x-ui.button type="submit" variant="secondary">{{ __('Filter') }}</x-ui.button>
            </form>
        @endif
        @if ($treeView)
            @include('tenant.materials.tree')
        @else
        <x-ui.table.toolbar>@if (request('book_id'))<input type="hidden" name="book_id" value="{{ request('book_id') }}">@endif</x-ui.table.toolbar>
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <x-ui.table.heading sort="name">{{ __('Name') }}</x-ui.table.heading>
                    <x-ui.table.heading>{{ __('Material type') }}</x-ui.table.heading>
                    <x-ui.table.heading>{{ __('Default unit') }}</x-ui.table.heading>
                    <x-ui.table.heading>{{ __('Status') }}</x-ui.table.heading>
                    <x-ui.table.heading sort="created_at">{{ __('Created') }}</x-ui.table.heading>
                    <x-ui.table.heading align="end">{{ __('Actions') }}</x-ui.table.heading>
                </tr>
            </x-slot:head>

            @forelse ($materials as $material)
                <x-ui.table.row>
                    <x-ui.table.cell><a href="{{ route('tenant.materials.show', $material->id) }}" class="inline-flex items-center gap-3 font-semibold hover:text-accent"><span class="grid size-9 shrink-0 place-items-center rounded-lg bg-primary/10 text-accent"><x-ui.icon name="box-seam" /></span>{{ $material->name }}</a></x-ui.table.cell>
                    <x-ui.table.cell>{{ $material->type === 'manufactured' ? __('Manufactured material') : __('Base material') }}</x-ui.table.cell>
                    <x-ui.table.cell>{{ $material->defaultUnitMapping?->defaultUnit?->code ?? __('Not configured') }}</x-ui.table.cell>
                    <x-ui.table.cell><x-ui.badge :tone="$material->is_active ? 'success' : 'neutral'">{{ $material->is_active ? __('Active') : __('Inactive') }}</x-ui.badge></x-ui.table.cell>
                    <x-ui.table.cell muted>{{ workspace_datetime($material->created_at, 'Y-m-d') }}</x-ui.table.cell>
                    <x-ui.table.actions>
                        <x-ui.table.action :href="route('tenant.materials.show', $material)" icon="eye">{{ __('View') }}</x-ui.table.action>
                    </x-ui.table.actions>
                </x-ui.table.row>
            @empty
                <x-ui.table.row>
                    <x-ui.table.cell colspan="7">
                        <x-ui.empty-state
                            icon="box-seam"
                            :title="request()->filled('search') ? __('No results match these filters.') : __('No materials yet.')"
                            compact
                        >
                            <x-slot:action>
                                @if (tenant_can('materials.create'))
                                    <x-ui.button :href="route('tenant.materials.create')" icon="plus-lg" size="sm">{{ __('New material') }}</x-ui.button>
                                @endif
                            </x-slot:action>
                        </x-ui.empty-state>
                    </x-ui.table.cell>
                </x-ui.table.row>
            @endforelse
        </x-ui.table>

        <x-ui.table.pagination :paginator="$materials" />
        @endif
    </div>
@endsection
