@extends('layouts.tenant')
@section('heading', $recipe->name)
@section('subtitle', __('Recipe'))
@section('actions')
    <x-ui.button size="sm" variant="ghost" :href="route('tenant.manufacturing.index', ['tab' => 'recipes'])">{{ __('Recipes') }}</x-ui.button>
@endsection
@section('content')
<div class="space-y-3">
    @php
        $recordSections = ['details' => ['Record details', 'info-circle'], 'components' => ['Components', 'boxes']];
        if (tenant_can('manufacturing.delete-recipe')) $recordSections['maintenance'] = ['Record maintenance', 'gear'];
    @endphp
    <x-ui.record-tabs :sections="$recordSections">
<x-ui.record-panel name="details">
    <section class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-900"><p class="mt-2 text-sm text-slate-500">{{ __('Output per batch') }}: {{ display_decimal($recipe->output_quantity) }} {{ $recipe->unit->name }} · {{ $recipe->material->name }}</p><x-ui.help :text="__('Create a new recipe for revisions. Existing production keeps its original snapshots.')" /></section>

</x-ui.record-panel>
<x-ui.record-panel name="components">
    <x-ui.table stacked :label="__('Components')">
        <x-slot:head><tr role="row">@foreach(['Material','Source inventory','Quantity','Unit cost','Cost currency'] as $heading)<x-ui.table.heading>{{ __($heading) }}</x-ui.table.heading>@endforeach</tr></x-slot:head>
        @foreach($components as $ingredient)
            <x-ui.table.row><x-ui.table.cell mobile-wide>{{ $ingredient->material_name }}</x-ui.table.cell><x-ui.table.cell :mobile-label="__('Source inventory')">{{ $ingredient->inventory_name }}</x-ui.table.cell><x-ui.table.cell :mobile-label="__('Quantity')"><bdi>{{ display_decimal($ingredient->quantity) }} {{ $ingredient->unit_name }}</bdi></x-ui.table.cell><x-ui.table.cell :mobile-label="__('Unit cost')"><bdi>{{ display_money($ingredient->unit_cost) }}</bdi></x-ui.table.cell><x-ui.table.cell :mobile-label="__('Cost currency')"><bdi>{{ $ingredient->currency_code }}</bdi></x-ui.table.cell></x-ui.table.row>
        @endforeach
    </x-ui.table>

</x-ui.record-panel>
@if (isset($recordSections['maintenance']))
<x-ui.record-panel name="maintenance">
    @if(tenant_can('manufacturing.delete-recipe'))<form method="POST" action="{{ route('tenant.manufacturing.recipes.destroy', $recipe->id) }}">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $recipe->version }}"><x-ui.button type="submit" variant="outline-danger">{{ __('Archive recipe') }}</x-ui.button></form>@endif

</x-ui.record-panel>
@endif
</x-ui.record-tabs>
</div>
@endsection
