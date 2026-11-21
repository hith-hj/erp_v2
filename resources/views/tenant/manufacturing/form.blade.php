@extends('layouts.tenant')
@section('heading', $recipe ? __('New recipe') : __('New production'))
@section('content')
<div class="mx-auto max-w-7xl space-y-5 pb-8">
    <x-ui.button variant="ghost" :href="route('tenant.manufacturing.index')">← {{ __('Manufacturing') }}</x-ui.button>
    <x-ui.help :text="$recipe ? __('Component quantities and unit costs describe one recipe batch. Create a new recipe for revisions.') : __('Drafts do not affect stock. Costs and conversions are snapshotted when the draft is created.')" />
    @if(!$recipe && $recipes->isEmpty())
        <x-ui.alert type="info">{{ __('Create a recipe before preparing production.') }}
            @if(tenant_can('manufacturing.create-recipe'))<a class="font-medium underline" href="{{ route('tenant.manufacturing.recipes.create') }}">{{ __('New recipe') }}</a>@endif
        </x-ui.alert>
    @endif
    <form method="POST" action="{{ route($recipe ? 'tenant.manufacturing.recipes.store' : 'tenant.manufacturing.store') }}" class="space-y-5">
        @csrf
        <input type="hidden" name="request_key" value="{{ old('request_key', (string) Illuminate\Support\Str::ulid()) }}">
        <section class="grid gap-4 rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-700 dark:bg-slate-900 md:grid-cols-2">
            @if($recipe)
                <x-ui.input name="name" :label="__('Recipe name')" required/>
                <div x-data="{ material: @js(old('material_id', '')), unit: @js(old('unit_id', '')), choices: @js($materialUnits) }" class="contents">
                    <x-ui.select name="material_id" x-model="material" :label="__('Output material')" :options="$materials" :placeholder="__('Select material')" required @change="unit = (choices[material] || []).find(u => u.default)?.id || (choices[material] || [])[0]?.id || ''"/>
                    <div><label for="output-unit" class="mb-1 block text-xs text-slate-500">{{ __('Output unit') }}</label><select id="output-unit" name="unit_id" x-model="unit" required class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"><option value="">{{ __('Select unit') }}</option><template x-for="u in choices[material] || []" :key="u.id"><option :value="u.id" x-text="u.name" :selected="unit === u.id"></option></template></select></div>
                </div>
                <x-ui.input name="output_quantity" :label="__('Output per batch')" value="1" inputmode="decimal" required/>
            @else
                <x-ui.select name="recipe_id" :label="__('Recipe')" :options="$recipes" :placeholder="__('Select recipe')" required/>
                <x-ui.select name="inventory_id" :label="__('Output inventory')" :options="$inventories" :placeholder="__('Select inventory')" required/>
                <x-ui.input name="quantity" :label="__('Output quantity in recipe unit')" inputmode="decimal" required/>
                <x-ui.select name="currency_id" :label="__('Production currency')" :options="$currencies" :placeholder="__('Select currency')" required/>
                <x-ui.input name="reference" :label="__('Reference')"/>
                <x-ui.input name="note" :label="__('Notes')"/>
            @endif
        </section>
        @if($recipe)
            @php($componentRows = array_map(fn ($line) => [...$line, 'unit_price' => $line['unit_cost'] ?? ''], array_values(old('components', []))))
            <section x-data="tradeLines(@js($componentRows), @js($materialUnits), null, @js(\App\Support\MoneyDisplay::precision()))" x-init="gridColumns = 6" class="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
                <div class="flex items-center justify-between p-4"><h2 class="font-semibold">{{ __('Components per batch') }}</h2><x-ui.button variant="secondary" type="button" @click="add()" x-bind:disabled="rows.length >= 100">{{ __('Add line') }}</x-ui.button></div>
                <x-ui.help :text="__('Arrow keys move between cells. Enter moves down and adds a row at the end. F2 edits a cell; Escape resumes navigation.')" />
                <div class="overflow-x-auto"><table class="w-full min-w-[950px] text-sm">
                    <thead class="bg-slate-50 text-xs text-slate-500 dark:bg-slate-800"><tr>
                        @foreach(['Material', 'Unit', 'Quantity', 'Unit cost', 'Source inventory', 'Cost currency', 'Remove'] as $heading)<th class="px-3 py-2 text-start" scope="col">{{ __($heading) }}</th>@endforeach
                    </tr></thead>
                    <tbody x-ref="lines" @keydown="navigate($event)" @focusout="delete $event.target.dataset.editing">
                        <template x-for="(row, index) in rows" :key="index"><tr class="border-t border-slate-200 dark:border-slate-700">
                            <td class="p-1"><select :aria-label="@js(__('Material')) + ' ' + (index+1)" :data-row="index" data-column="0" :name="'components['+index+'][material_id]'" x-model="row.material_id" @change="changeMaterial(row)" required class="w-full rounded border border-slate-300 bg-white p-2 dark:border-slate-700 dark:bg-slate-900"><option value="">{{ __('Select material') }}</option>@foreach($materials as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></td>
                            <td class="p-1"><select :aria-label="@js(__('Unit')) + ' ' + (index+1)" :data-row="index" data-column="1" :name="'components['+index+'][unit_id]'" x-model="row.unit_id" required class="w-full rounded border border-slate-300 bg-white p-2 dark:border-slate-700 dark:bg-slate-900"><option value="">{{ __('Select unit') }}</option><template x-for="u in units(row)" :key="u.id"><option :value="u.id" x-text="u.name" :selected="row.unit_id === u.id"></option></template></select></td>
                            <td class="p-1"><input :aria-label="@js(__('Quantity')) + ' ' + (index+1)" :data-row="index" data-column="2" :name="'components['+index+'][quantity]'" x-model="row.quantity" required inputmode="decimal" class="w-full rounded border border-slate-300 bg-white p-2 dark:border-slate-700 dark:bg-slate-900"></td>
                            <td class="p-1"><input :aria-label="@js(__('Unit cost')) + ' ' + (index+1)" :data-row="index" data-column="3" :name="'components['+index+'][unit_cost]'" x-model="row.unit_price" required inputmode="decimal" class="w-full rounded border border-slate-300 bg-white p-2 dark:border-slate-700 dark:bg-slate-900"></td>
                            <td class="p-1"><select :aria-label="@js(__('Source inventory')) + ' ' + (index+1)" :data-row="index" data-column="4" :name="'components['+index+'][inventory_id]'" x-model="row.inventory_id" required class="w-full rounded border border-slate-300 bg-white p-2 dark:border-slate-700 dark:bg-slate-900"><option value="">{{ __('Select inventory') }}</option>@foreach($inventories as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></td>
                            <td class="p-1"><select :aria-label="@js(__('Cost currency')) + ' ' + (index+1)" :data-row="index" data-column="5" :name="'components['+index+'][currency_id]'" x-model="row.currency_id" required class="w-full rounded border border-slate-300 bg-white p-2 dark:border-slate-700 dark:bg-slate-900"><option value="">{{ __('Select currency') }}</option>@foreach($currencies as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></td>
                            <td class="p-1"><button type="button" @click="remove(index)" :aria-label="@js(__('Remove line')) + ' ' + (index+1)" class="p-2 text-red-600">×</button></td>
                        </tr></template>
                    </tbody>
                </table></div>
            </section>
        @endif
        <div class="flex justify-end gap-3"><x-ui.button variant="secondary" :href="route('tenant.manufacturing.index')">{{ __('Cancel') }}</x-ui.button><x-ui.button type="submit">{{ $recipe ? __('Create recipe') : __('Save draft') }}</x-ui.button></div>
    </form>
</div>
@endsection
