<section x-data="tradeLines(@js(array_values(old('lines', $lines))), @js($materialUnits))" class="overflow-hidden rounded-xl border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-3 dark:border-slate-700">
        <h2 class="font-semibold">{{ __('Materials') }} <span class="text-sm text-slate-500" x-text="'(' + rows.length + '/100)' "></span></h2>
        <div class="flex items-center gap-2">
            <label for="line-count" class="text-sm">{{ __('Rows count') }}</label>
            <input id="line-count" type="number" min="1" max="30" x-model="addCount" @keydown.enter.prevent="add(addCount)" class="w-20 rounded-lg border border-slate-300 px-2 py-1 text-sm dark:border-slate-700 dark:bg-slate-800">
            <x-ui.button type="button" variant="secondary" @click="add(addCount)" x-bind:disabled="rows.length >= 100">{{ __('Add lines') }}</x-ui.button>
        </div>
    </div>
    <p id="line-keyboard-help" class="px-4 py-2 text-xs text-slate-500 dark:text-slate-400">{{ __('Arrow keys move between cells. Enter moves down and adds a row at the end. F2 edits a cell; Escape resumes navigation.') }}</p>
    <div class="overflow-x-auto">
        <table class="w-full min-w-[760px] border-collapse text-sm" aria-describedby="line-keyboard-help">
            <thead class="bg-slate-50 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                <tr>
                    <th scope="col" class="w-10 px-3 py-2">#</th>
                    <th scope="col" class="w-1/3 px-3 py-2 text-start">{{ __('Material') }}</th>
                    <th scope="col" class="px-3 py-2 text-start">{{ __('Unit') }}</th>
                    <th scope="col" class="px-3 py-2 text-start">{{ __('Quantity') }}</th>
                    <th scope="col" class="px-3 py-2 text-start">{{ __('Unit price') }}</th>
                    <th scope="col" class="px-3 py-2 text-end">{{ __('Total') }}</th>
                    <th scope="col" class="w-12 px-3 py-2"><span class="sr-only">{{ __('Remove') }}</span></th>
                </tr>
            </thead>
            <tbody x-ref="lines" @keydown="navigate($event)" @focusout="delete $event.target.dataset.editing" class="divide-y divide-slate-200 dark:divide-slate-700">
                <template x-for="(row, index) in rows" :key="index">
                    <tr class="focus-within:bg-primary/5">
                        <th scope="row" class="px-3 text-xs font-normal text-slate-500" x-text="index + 1"></th>
                        <td class="p-1">
                            <select :aria-label="@js(__('Material')) + ' ' + (index + 1)" :data-row="index" data-column="0" :name="'lines['+index+'][material_id]'" x-model="row.material_id" @change="changeMaterial(row)" :required="rows.length === 1 || Object.values(row).some(value => value !== null && String(value).trim() !== '')" class="w-full rounded border border-slate-300 bg-white px-2 py-2 focus:ring-2 focus:ring-primary dark:border-slate-700 dark:bg-slate-900">
                                <option value="">{{ __('Select material') }}</option>
                                @foreach($materials as $id => $name)
                                    <option value="{{ $id }}">{{ $name }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td class="p-1">
                            <select :aria-label="@js(__('Unit')) + ' ' + (index + 1)" :data-row="index" data-column="1" :name="'lines['+index+'][unit_id]'" x-model="row.unit_id" :required="rows.length === 1 || Object.values(row).some(value => value !== null && String(value).trim() !== '')" class="w-full rounded border border-slate-300 bg-white px-2 py-2 focus:ring-2 focus:ring-primary dark:border-slate-700 dark:bg-slate-900">
                                <option value="">{{ __('Select unit') }}</option>
                                <template x-for="unit in units(row)" :key="unit.id"><option :value="unit.id" x-text="unit.name" :selected="unit.id === row.unit_id"></option></template>
                            </select>
                        </td>
                        <td class="p-1"><input :aria-label="@js(__('Quantity')) + ' ' + (index + 1)" :data-row="index" data-column="2" :name="'lines['+index+'][quantity]'" x-model="row.quantity" inputmode="decimal" :required="rows.length === 1 || Object.values(row).some(value => value !== null && String(value).trim() !== '')" class="w-full min-w-28 rounded border border-slate-300 bg-white px-2 py-2 tabular-nums focus:ring-2 focus:ring-primary dark:border-slate-700 dark:bg-slate-900"></td>
                        <td class="p-1"><input :aria-label="@js(__('Unit price')) + ' ' + (index + 1)" :data-row="index" data-column="3" :name="'lines['+index+'][unit_price]'" x-model="row.unit_price" inputmode="decimal" :required="rows.length === 1 || Object.values(row).some(value => value !== null && String(value).trim() !== '')" class="w-full min-w-28 rounded border border-slate-300 bg-white px-2 py-2 tabular-nums focus:ring-2 focus:ring-primary dark:border-slate-700 dark:bg-slate-900"></td>
                        <td class="px-3 py-2 text-end tabular-nums"><output x-text="lineTotal(row)"></output></td>
                        <td class="px-2"><button type="button" @click="remove(index)" :aria-label="@js(__('Remove line')) + ' ' + (index + 1)" class="rounded p-2 text-red-600 hover:bg-red-50 focus:ring-2 focus:ring-red-500 dark:hover:bg-red-950"><span aria-hidden="true">×</span></button></td>
                    </tr>
                </template>
            </tbody>
            <tfoot class="border-t border-slate-200 bg-slate-50 font-semibold dark:border-slate-700 dark:bg-slate-800"><tr><th colspan="5" class="px-3 py-3 text-end">{{ __('Total') }}</th><td class="px-3 py-3 text-end tabular-nums"><output x-text="total"></output></td><td></td></tr></tfoot>
        </table>
    </div>
    <div class="border-t border-slate-200 px-4 py-3 dark:border-slate-700"><x-ui.button type="button" variant="secondary" @click="add()" x-bind:disabled="rows.length >= 100">{{ __('Add line') }}</x-ui.button></div>
</section>
