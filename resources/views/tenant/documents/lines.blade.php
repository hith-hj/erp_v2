<section class="rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-3 py-2 dark:border-slate-700">
        <div class="flex flex-wrap items-center gap-2">
        <h2 class="font-semibold">{{ __('Materials') }} <bdi class="text-xs text-slate-600 dark:text-slate-300" x-text="rows.length + '/100'"></bdi></h2>
            <x-ui.help id="line-keyboard-help" class="hidden md:inline-flex" :text="__('Arrow keys move between cells. Enter moves down and adds a row at the end. F2 edits a cell; Escape resumes navigation.')" />
            <x-ui.help id="sale-material-help" x-show="kind === 'sale'" x-cloak :text="__('Sale materials come from the selected inventory. Availability is current stock, not a reservation; stock is checked again when posting.')" />
        </div>
        <div class="flex flex-wrap items-center gap-1.5">
            <p class="px-1 text-sm" x-show="loading" x-cloak role="status">
                <x-ui.icon name="arrow-repeat" />
                <span class="sr-only">{{ __('Loading material availability…') }}</span>
                <p class="px-4 py-2 text-sm" x-show="kind === 'sale' && !loading && !availabilityError && choices().length === 0" x-cloak>{{ __('No stocked materials are available in this inventory.') }}</p>
            </p>
            <div class="hidden items-center gap-1.5 md:flex">
                <label for="line-count" class="sr-only">{{ __('Rows count') }}</label>
                <input id="line-count" type="number" min="1" max="30" x-model="addCount" @keydown.enter.prevent="add(addCount)" class="w-16 rounded-lg border border-slate-300 px-2 py-1 text-sm dark:border-slate-700 dark:bg-slate-800">
                <x-ui.button type="button" size="sm" variant="secondary" @click="add(addCount)" x-bind:disabled="rows.length >= 100">{{ __('Add lines') }}</x-ui.button>
            </div>
            <x-ui.button x-show="kind === 'sale'" x-cloak type="button" size="sm" variant="secondary" @click="refreshMaterials('')" x-bind:disabled="loading">{{ __('Refresh materials') }}</x-ui.button>
        </div>
    </div>

    <div class="px-4 py-2 text-sm text-red-600" x-show="availabilityError" x-cloak role="alert">{{ __('Could not load material availability. Retry before saving.') }} <button type="button" @click="refreshMaterials()" class="underline">{{ __('Retry') }}</button>
    </div>
    <div class="ui-line-editor overflow-x-auto">
        <table role="table" class="w-full min-w-[760px] border-collapse text-sm" aria-label="{{ __('Materials') }}">
            <thead role="rowgroup" class="bg-slate-50 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                <tr role="row">
                    <th scope="col" class="w-10 px-3 py-2">#</th>
                    <th scope="col" class="w-1/3 px-3 py-2 text-start">{{ __('Material') }}</th>
                    <th scope="col" class="px-3 py-2 text-start">{{ __('Unit') }}</th>
                    <th scope="col" x-show="kind === 'sale'" class="px-3 py-2 text-start">{{ __('Available quantity') }}</th>
                    <th scope="col" class="px-3 py-2 text-start">{{ __('Quantity') }}</th>
                    <th scope="col" class="px-3 py-2 text-start">{{ __('Unit price') }}</th>
                    <th scope="col" class="px-3 py-2 text-end">{{ __('Total') }}</th>
                    <th scope="col" class="w-12 px-3 py-2"><span class="sr-only">{{ __('Remove') }}</span></th>
                </tr>
            </thead>
            <tbody role="rowgroup" x-ref="lines" @keydown="navigate($event)" @focusout="delete $event.target.dataset.editing" class="divide-y divide-slate-200 dark:divide-slate-700">
                <template x-for="(row, index) in rows" :key="index">
                    <tr role="row" class="focus-within:bg-primary/5">
                        <th role="rowheader" scope="row" class="ui-line-number px-3 text-xs font-normal text-slate-500" x-text="index + 1"></th>
                        <td role="cell" class="ui-line-wide ui-line-material p-1">
                            <span aria-hidden="true" class="ui-line-label hidden">{{ __('Material') }} <bdi x-text="index + 1"></bdi></span>
                            <div x-data="materialPicker({ choices: () => choices(), selected: () => row.material_id, label: id => unavailable(row) ? @js(__('Unavailable material')) + ': ' + (materialNames[id] ?? id) : materialLabel({id, name: materialNames[id] ?? id}), select: id => { row.material_id = id; changeMaterial(row); }, search: query => refreshMaterials(query) })" @click.outside="close()" @resize.window="close()" @scroll.window.capture="position()">
                                <input type="hidden" :name="'lines['+index+'][material_id]'" :value="row.material_id">
                                <input x-ref="input" x-effect="$el.setCustomValidity(row.material_id || !query ? '' : @js(__('Select a material from the list.')))" type="text" role="combobox" aria-haspopup="listbox" aria-autocomplete="list" autocomplete="off" :aria-label="@js(__('Material')) + ' ' + (index + 1)" :aria-expanded="open" :aria-controls="'material-list-'+index" :aria-activedescendant="open && matches()[highlighted] ? 'material-option-'+index+'-'+highlighted : null" :data-row="index" data-column="0" :value="open ? query : selectedLabel()" :placeholder="@js(__('Search and select material'))" @focus="openPicker()" @click="if (!open) openPicker()" @input="type($event.target.value)" @keydown="keydown($event)" :required="rows.length === 1 || Object.values(row).some(value => value !== null && String(value).trim() !== '')" class="w-full rounded border border-slate-300 bg-white px-2 py-2 focus:ring-2 focus:ring-primary dark:border-slate-700 dark:bg-slate-900">
                                <div x-ref="list" x-show="open" x-cloak :id="'material-list-'+index" role="listbox" :aria-label="@js(__('Material'))" :style="placement" class="fixed z-50 overflow-y-auto rounded-lg border border-slate-300 bg-white p-1 shadow-xl dark:border-slate-600 dark:bg-slate-900">
                                    <p x-show="loading" class="px-3 py-2 text-sm" role="status">{{ __('Loading material availability…') }}</p>
                                    <p x-show="!loading && matches().length === 0" class="px-3 py-2 text-sm">{{ __('No matching materials.') }}</p>
                                    <template x-for="(material, choiceIndex) in matches()" :key="material.id">
                                        <button type="button" role="option" tabindex="-1" :id="'material-option-'+index+'-'+choiceIndex" :aria-selected="choiceIndex === highlighted" @mousedown.prevent @click="choose(material)" @mouseenter="highlighted = choiceIndex" :class="choiceIndex === highlighted ? 'bg-primary/10 text-accent' : ''" class="block w-full rounded px-3 py-2 text-start text-sm hover:bg-primary/10" x-text="materialLabel(material)"></button>
                                    </template>
                                </div>
                            </div>
                        </td>
                        <td role="cell" class="p-1">
                            <span aria-hidden="true" class="ui-line-label hidden">{{ __('Unit') }}</span>
                            <select :aria-label="@js(__('Unit')) + ' ' + (index + 1)" :data-row="index" data-column="1" :name="'lines['+index+'][unit_id]'" x-model="row.unit_id" @change="clearCard(row)" :required="rows.length === 1 || Object.values(row).some(value => value !== null && String(value).trim() !== '')" class="w-full rounded border border-slate-300 bg-white px-2 py-2 focus:ring-2 focus:ring-primary dark:border-slate-700 dark:bg-slate-900">
                                <option value="">{{ __('Select unit') }}</option>
                                <template x-for="unit in units(row)" :key="unit.id"><option :value="unit.id" x-text="unit.name" :selected="unit.id === row.unit_id"></option></template>
                            </select>
                        </td>
                        <td role="cell" x-show="kind === 'sale'" x-cloak class="ui-line-stock px-3 py-2 tabular-nums" :class="exceedsStock(row) ? 'text-red-700 dark:text-red-300' : 'text-slate-600 dark:text-slate-300'">
                            <span aria-hidden="true" class="ui-line-label hidden">{{ __('Available quantity') }}</span>
                            <bdi><span x-text="row.material_id ? available(row) : '—'"></span> <span x-show="row.material_id" x-text="units(row).find(unit => unit.id === row.unit_id)?.code ?? ''"></span></bdi>
                            <span x-show="exceedsStock(row)" class="block text-xs leading-tight">{{ __('Requested quantities exceed available stock.') }}</span>
                        </td>
                        <td role="cell" class="p-1"><span aria-hidden="true" class="ui-line-label hidden">{{ __('Quantity') }}</span><input :aria-label="@js(__('Quantity')) + ' ' + (index + 1)" :data-row="index" data-column="2" :name="'lines['+index+'][quantity]'" x-model="row.quantity" inputmode="decimal" dir="ltr" :required="rows.length === 1 || Object.values(row).some(value => value !== null && String(value).trim() !== '')" class="w-full min-w-28 rounded border border-slate-300 bg-white px-2 py-2 tabular-nums focus:ring-2 focus:ring-primary dark:border-slate-700 dark:bg-slate-900"></td>
                        <td role="cell" class="p-1 align-middle">
                            <span aria-hidden="true" class="ui-line-label hidden">{{ __('Unit price') }}</span>
                            <div class="ui-line-price-control flex h-9 min-w-48 items-stretch overflow-hidden rounded-lg border border-slate-300 bg-white focus-within:border-primary focus-within:ring-2 focus-within:ring-primary/30 dark:border-slate-700 dark:bg-slate-900">
                            <select x-cloak x-show="kind === 'sale' && cardsFor(row).length" :name="'lines['+index+'][price_card_id]'" x-model="row.price_card_id" @change="selectCard(row)" :aria-label="@js(__('Price card')) + ' ' + (index + 1)" class="h-full w-28 shrink-0 truncate border-0 border-e border-slate-300 bg-slate-50 px-2 py-1 text-sm outline-none focus:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:focus:bg-slate-700">
                                <option value="">{{ __('Manual price') }}</option>
                                <template x-for="card in cardsFor(row)" :key="card.id"><option :value="card.id" x-text="card.name + ' · ' + card.price"></option></template>
                            </select>
                            <input @input="row.price_card_id = ''" :aria-label="@js(__('Unit price')) + ' ' + (index + 1)" :data-row="index" data-column="3" :name="'lines['+index+'][unit_price]'" x-model="row.unit_price" inputmode="decimal" dir="ltr" placeholder="0.000" :required="rows.length === 1 || Object.values(row).some(value => value !== null && String(value).trim() !== '')" class="h-full w-full min-w-20 flex-1 border-0 bg-transparent px-3 py-1 text-end tabular-nums outline-none placeholder:text-slate-400">
                            </div>
                        </td>
                        <td role="cell" class="px-3 py-2 tabular-nums md:text-end"><span aria-hidden="true" class="ui-line-label hidden">{{ __('Total') }}</span><output dir="ltr" x-text="lineTotal(row)"></output></td>
                        <td role="cell" class="ui-line-remove px-2"><button type="button" @click="remove(index)" :aria-label="@js(__('Remove line')) + ' ' + (index + 1)" class="grid size-9 place-items-center rounded text-red-700 hover:bg-red-50 focus:ring-2 focus:ring-red-500 dark:text-red-300 dark:hover:bg-red-950"><span aria-hidden="true">×</span></button></td>
                    </tr>
                </template>
            </tbody>
        </table>
    </div>
</section>
