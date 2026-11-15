@extends('layouts.tenant')
@section('heading', __('Manufacturing'))
@section('actions')
        <div class="flex flex-wrap gap-2">
            @if(tenant_can('manufacturing.export'))<x-ui.button variant="secondary" :href="route('tenant.manufacturing.export', request()->only('search'))">{{ __('Export CSV') }}</x-ui.button><x-ui.button variant="secondary" onclick="window.print()">{{ __('Print') }}</x-ui.button>@endif
            @if(tenant_can('manufacturing.create-recipe'))<x-ui.button variant="secondary" :href="route('tenant.manufacturing.recipes.create')">{{ __('New recipe') }}</x-ui.button>@endif
            @if(tenant_can('manufacturing.create'))<x-ui.button :href="route('tenant.manufacturing.create')">{{ __('New production') }}</x-ui.button>@endif
        </div>
@endsection
@section('content')
<div class="mx-auto max-w-7xl space-y-6 pb-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <x-ui.help :text="__('Define a recipe, prepare a draft, then post production.')" />

    </div>
    <form method="GET" class="flex items-end gap-3"><x-ui.input name="search" :label="__('Reference')" :value="request('search')"/><x-ui.button type="submit" variant="secondary">{{ __('Search') }}</x-ui.button></form>
    <h2 class="font-semibold">{{ __('Production runs') }}</h2>
    <x-ui.table>
        <x-slot:head><tr><x-ui.table.heading>{{ __('Reference') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Recipe') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Quantity') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Total cost') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Status') }}</x-ui.table.heading></tr></x-slot:head>
        @forelse($runs as $run)
            <x-ui.table.row><x-ui.table.cell><a class="text-primary hover:underline" href="{{ route('tenant.manufacturing.show', $run->id) }}">{{ $run->reference ?: $run->id }}</a></x-ui.table.cell><x-ui.table.cell>{{ $run->recipe->name }}</x-ui.table.cell><x-ui.table.cell>{{ display_decimal($run->quantity) }}</x-ui.table.cell><x-ui.table.cell>{{ display_decimal($run->total_cost) }} {{ $run->currency_code }}</x-ui.table.cell><x-ui.table.cell><span class="rounded-full bg-slate-100 px-2 py-1 text-xs dark:bg-slate-800">{{ __(ucfirst($run->status)) }}</span></x-ui.table.cell></x-ui.table.row>
        @empty
            <x-ui.table.row><x-ui.table.cell colspan="5">{{ __('No production yet. Create a recipe to get started.') }}</x-ui.table.cell></x-ui.table.row>
        @endforelse
    </x-ui.table>
    {{ $runs->links() }}
    <h2 class="font-semibold">{{ __('Recipes') }}</h2>
    <x-ui.table>
        <x-slot:head><tr><x-ui.table.heading>{{ __('Recipe') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Output material') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Output per batch') }}</x-ui.table.heading></tr></x-slot:head>
        @forelse($recipes as $recipe)
            <x-ui.table.row><x-ui.table.cell><a class="text-primary hover:underline" href="{{ route('tenant.manufacturing.recipes.show', $recipe->id) }}">{{ $recipe->name }}</a></x-ui.table.cell><x-ui.table.cell>{{ $recipe->material->name }}</x-ui.table.cell><x-ui.table.cell>{{ display_decimal($recipe->output_quantity) }}</x-ui.table.cell></x-ui.table.row>
        @empty
            <x-ui.table.row><x-ui.table.cell colspan="3">{{ __('No recipes yet.') }}</x-ui.table.cell></x-ui.table.row>
        @endforelse
    </x-ui.table>
    {{ $recipes->links() }}
</div>
@endsection
