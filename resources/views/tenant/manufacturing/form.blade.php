@extends('layouts.tenant')
@section('heading', $recipe ? __('New recipe') : __('New production'))
@section('actions')
    <x-ui.button size="sm" variant="ghost" :href="route('tenant.manufacturing.index', ['tab' => $recipe ? 'recipes' : 'runs'])">{{ __('Manufacturing') }}</x-ui.button>
    <x-ui.help :text="$recipe ? __('Component quantities and unit costs describe one recipe batch. Create a new recipe for revisions.') : __('Drafts do not affect stock. Costs and conversions are snapshotted when the draft is created.')" />
@endsection
@section('content')
<div class="space-y-3">
    @if(!$recipe && $recipes->isEmpty())
        <x-ui.alert type="info">{{ __('Create a recipe before preparing production.') }}
            @if(tenant_can('manufacturing.create-recipe'))<a class="font-medium underline" href="{{ route('tenant.manufacturing.recipes.create') }}">{{ __('New recipe') }}</a>@endif
        </x-ui.alert>
    @endif
    @php($componentRows = array_map(fn ($line) => [...$line, 'unit_price' => $line['unit_cost'] ?? ''], array_values(old('components', []))))
    <form method="POST" action="{{ route($recipe ? 'tenant.manufacturing.recipes.store' : 'tenant.manufacturing.store') }}" class="space-y-3"
          @if($recipe) x-data="tradeLines(@js($componentRows), @js($materialUnits))" x-init="gridColumns = 6" @endif>
        @csrf
        <input type="hidden" name="request_key" value="{{ old('request_key', (string) Illuminate\Support\Str::ulid()) }}">
        <section class="grid grid-cols-2 gap-x-3 gap-y-2 rounded-xl border border-slate-200 bg-white p-3 dark:border-slate-700 dark:bg-slate-900 lg:grid-cols-3">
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
            <section class="rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
                <div class="flex items-center gap-2 border-b border-slate-200 px-3 py-2 dark:border-slate-700">
                    <h2 class="font-semibold">{{ __('Components per batch') }}</h2>
                    <bdi class="text-xs text-slate-600 dark:text-slate-300" x-text="rows.length + '/100'"></bdi>
                    <x-ui.help class="hidden xl:inline-flex" :text="__('Arrow keys move between cells. Enter moves down and adds a row at the end. F2 edits a cell; Escape resumes navigation.')" />
                </div>
                <div class="ui-line-editor overflow-x-auto"><table role="table" aria-label="{{ __('Components per batch') }}" class="w-full min-w-[950px] text-sm">
                    <thead role="rowgroup" class="bg-slate-50 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300"><tr role="row">
                        @foreach(['Material', 'Unit', 'Quantity', 'Unit cost', 'Source inventory', 'Cost currency', 'Remove'] as $heading)<th class="px-3 py-2 text-start" scope="col">{{ __($heading) }}</th>@endforeach
                    </tr></thead>
                    <tbody role="rowgroup" x-ref="lines" @keydown="navigate($event)" @focusout="delete $event.target.dataset.editing" class="divide-y divide-slate-200 dark:divide-slate-700">
                        <template x-for="(row, index) in rows" :key="index"><tr role="row">
                            <td role="cell" class="ui-line-material p-1"><span aria-hidden="true" class="ui-line-label hidden">{{ __('Material') }} <bdi x-text="index + 1"></bdi></span><select :aria-label="@js(__('Material')) + ' ' + (index+1)" :data-row="index" data-column="0" :name="'components['+index+'][material_id]'" x-model="row.material_id" @change="changeMaterial(row)" required class="w-full rounded border border-slate-300 bg-white p-2 dark:border-slate-700 dark:bg-slate-900"><option value="">{{ __('Select material') }}</option>@foreach($materials as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></td>
                            <td role="cell" class="p-1"><span aria-hidden="true" class="ui-line-label hidden">{{ __('Unit') }}</span><select :aria-label="@js(__('Unit')) + ' ' + (index+1)" :data-row="index" data-column="1" :name="'components['+index+'][unit_id]'" x-model="row.unit_id" required class="w-full rounded border border-slate-300 bg-white p-2 dark:border-slate-700 dark:bg-slate-900"><option value="">{{ __('Select unit') }}</option><template x-for="u in units(row)" :key="u.id"><option :value="u.id" x-text="u.name" :selected="row.unit_id === u.id"></option></template></select></td>
                            <td role="cell" class="p-1"><span aria-hidden="true" class="ui-line-label hidden">{{ __('Quantity') }}</span><input :aria-label="@js(__('Quantity')) + ' ' + (index+1)" :data-row="index" data-column="2" :name="'components['+index+'][quantity]'" x-model="row.quantity" required inputmode="decimal" dir="ltr" class="w-full rounded border border-slate-300 bg-white p-2 dark:border-slate-700 dark:bg-slate-900"></td>
                            <td role="cell" class="p-1"><span aria-hidden="true" class="ui-line-label hidden">{{ __('Unit cost') }}</span><input :aria-label="@js(__('Unit cost')) + ' ' + (index+1)" :data-row="index" data-column="3" :name="'components['+index+'][unit_cost]'" x-model="row.unit_price" required inputmode="decimal" dir="ltr" class="w-full rounded border border-slate-300 bg-white p-2 dark:border-slate-700 dark:bg-slate-900"></td>
                            <td role="cell" class="p-1"><span aria-hidden="true" class="ui-line-label hidden">{{ __('Source inventory') }}</span><select :aria-label="@js(__('Source inventory')) + ' ' + (index+1)" :data-row="index" data-column="4" :name="'components['+index+'][inventory_id]'" x-model="row.inventory_id" required class="w-full rounded border border-slate-300 bg-white p-2 dark:border-slate-700 dark:bg-slate-900"><option value="">{{ __('Select inventory') }}</option>@foreach($inventories as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></td>
                            <td role="cell" class="p-1"><span aria-hidden="true" class="ui-line-label hidden">{{ __('Cost currency') }}</span><select :aria-label="@js(__('Cost currency')) + ' ' + (index+1)" :data-row="index" data-column="5" :name="'components['+index+'][currency_id]'" x-model="row.currency_id" required class="w-full rounded border border-slate-300 bg-white p-2 dark:border-slate-700 dark:bg-slate-900"><option value="">{{ __('Select currency') }}</option>@foreach($currencies as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach</select></td>
                            <td role="cell" class="ui-line-remove p-1"><button type="button" @click="remove(index)" :aria-label="@js(__('Remove line')) + ' ' + (index+1)" class="grid size-9 place-items-center rounded text-red-700 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-950"><span aria-hidden="true">×</span></button></td>
                        </tr></template>
                    </tbody>
                </table></div>
            </section>
        @endif
        <div class="sticky bottom-1 z-20 flex flex-wrap items-center gap-1.5 rounded-xl border border-slate-200 bg-white/95 p-2 shadow-lg backdrop-blur dark:border-slate-700 dark:bg-slate-900/95">
            @if($recipe)<x-ui.button type="button" size="sm" variant="secondary" icon="plus-lg" x-on:click="add()" x-bind:disabled="rows.length >= 100">{{ __('Add line') }}</x-ui.button>@endif
            <div class="ms-auto flex flex-wrap items-center gap-1.5">
                <x-ui.button size="sm" variant="ghost" :href="route('tenant.manufacturing.index', ['tab' => $recipe ? 'recipes' : 'runs'])">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button size="sm" type="submit" :disabled="!$recipe && $recipes->isEmpty()">{{ $recipe ? __('Create recipe') : __('Save draft') }}</x-ui.button>
            </div>
        </div>
    </form>
</div>
@endsection
