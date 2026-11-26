@if(tenant_can('accounting.view') || tenant_can('partners.view'))
@php($entryChoices = app(\App\Services\Accounting\LedgerEntries::class)->choices())
<div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900 print:hidden">

    <form method="POST" action="{{ route('tenant.ledgers.entries.store') }}" class="mt-4 space-y-4"
          x-data="ledgerEntries(@js($entryChoices), @js(old('rows')), @js(old('cashier_id', $cashierId)))" x-on:submit="busy = true">
        @csrf
        <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::ulid()) }}">
        @if($errors->any())<div role="alert" class="text-sm text-red-600">@foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
        <p class="text-sm text-slate-600 dark:text-slate-300">{{ __('Credit adds cash. Debit removes cash. Amounts use the cashier currency; partner balances use the selected currency and current exchange rate.') }}</p>
        <div class="flex flex-wrap items-end gap-4 rounded-lg bg-slate-50 p-4 dark:bg-slate-950"><label class="min-w-56 flex-1 text-sm font-medium">{{ __('Cashier') }}<select name="cashier_id" required x-model="cashier" x-on:change="changeCashier()" class="mt-1 block w-full rounded-lg border border-slate-300 p-2.5 dark:border-slate-700 dark:bg-slate-800"><option value="">{{ __('Select') }}</option><template x-for="item in choices.cashiers" :key="item.id"><option :value="item.id" x-text="item.name"></option></template></select></label>
            <label>{{ __('Currency') }}<select x-model="currency" x-on:change="rows.forEach(row => row.currency_id = currency)" class="block rounded border p-2 dark:bg-slate-800"><template x-for="item in choices.currencies" :key="item.id"><option :value="item.id" x-text="item.code"></option></template></select></label>
            <label>{{ __('Rows to add') }}<input type="number" min="1" max="50" x-model="count" class="block w-full rounded-lg border border-slate-300 p-2.5 dark:border-slate-700 dark:bg-slate-800"></label>
            <x-ui.button type="button" variant="secondary" x-on:click="add()" x-bind:disabled="rows.length >= 50">{{ __('Add rows') }}</x-ui.button>
        </div>
        <div class="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-700">
            <table class="w-full min-w-[640px] table-fixed text-sm"><colgroup><col class="w-[36%]"><col class="w-[16%]"><col class="w-[18%]"><col class="w-[18%]"><col class="w-[12%]"></colgroup><thead class="bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300"><tr>@foreach(['Account','Currency','Debit','Credit','Actions'] as $heading)<th class="px-3 py-3 text-start font-semibold">{{ __($heading) }}</th>@endforeach</tr></thead>
                <tbody x-on:keydown="navigate($event)">
                <template x-for="(row, index) in rows" :key="row.id"><tr class="border-t border-slate-200 even:bg-slate-50/60 dark:border-slate-800 dark:even:bg-slate-950/40">
                    <td class="p-2">
                        <div x-data="materialPicker({ choices: () => choices.accounts, selected: () => row.account, label: id => choices.accounts.find(item => item.id === id)?.name ?? '', select: id => row.account = id, search: () => {} })"
                             @click.outside="close()" @resize.window="close()" @scroll.window.capture="position()">
                            <input type="hidden" :name="`rows[${index}][account]`" :value="row.account">
                            <input x-ref="input" type="text" role="combobox" aria-haspopup="listbox" aria-autocomplete="list" autocomplete="off" required
                                   :aria-label="@js(__('Account'))" :aria-expanded="open" :aria-controls="'ledger-accounts-'+row.id"
                                   :aria-activedescendant="open && matches()[highlighted] ? 'ledger-account-'+row.id+'-'+highlighted : null"
                                   :value="open ? query : selectedLabel()" placeholder="{{ __('Search by name') }}"
                                   x-effect="$el.setCustomValidity(row.account ? '' : @js(__('Select an account from the list.')))"
                                   @click="if (!open) openPicker()" @input="type($event.target.value)" @keydown="keydown($event)"
                                   class="w-full rounded-lg border border-slate-300 p-2.5 dark:border-slate-700 dark:bg-slate-800">
                            <div x-ref="list" x-show="open" x-cloak :id="'ledger-accounts-'+row.id" role="listbox" :aria-label="@js(__('Account'))"
                                 :style="placement" class="fixed z-50 overflow-y-auto rounded-lg border border-slate-300 bg-white p-1 shadow-xl dark:border-slate-600 dark:bg-slate-900">
                                <p x-show="matches().length === 0" class="px-3 py-2 text-sm">{{ __('No matching accounts.') }}</p>
                                <template x-for="(account, choiceIndex) in matches()" :key="account.id">
                                    <button type="button" role="option" tabindex="-1" :id="'ledger-account-'+row.id+'-'+choiceIndex"
                                            :aria-selected="choiceIndex === highlighted" @mousedown.prevent @click="choose(account)" @mouseenter="highlighted = choiceIndex"
                                            :class="choiceIndex === highlighted ? 'bg-primary/10 text-accent' : ''"
                                            class="block w-full rounded px-3 py-2 text-start text-sm hover:bg-primary/10" x-text="account.name"></button>
                                </template>
                            </div>
                        </div>
                    </td>
                    <td class="p-2"><select required :aria-label="@js(__('Currency'))" :name="`rows[${index}][currency_id]`" x-model="row.currency_id" class="w-full rounded-lg border border-slate-300 p-2.5 dark:border-slate-700 dark:bg-slate-800"><template x-for="item in choices.currencies" :key="item.id"><option :value="item.id" x-text="item.code"></option></template></select></td>
                    @foreach(['debit' => 'Debit', 'credit' => 'Credit'] as $field => $label)
                    <td class="p-2"><input inputmode="decimal" :aria-label="@js(__($label))" :name="`rows[${index}][{{ $field }}]`" x-model="row.{{ $field }}" :disabled="!!row.{{ $field === 'debit' ? 'credit' : 'debit' }}" class="w-full rounded-lg border border-slate-300 p-2.5 text-end font-mono tabular-nums dark:border-slate-700 disabled:opacity-40 dark:bg-slate-800"></td>
                    @endforeach
                    <td class="p-2"><x-ui.button type="button" variant="secondary" x-on:click="remove(row.id)" x-bind:disabled="rows.length === 1">{{ __('Remove') }}</x-ui.button></td>
                </tr></template>
                </tbody>
            </table>
        </div>
        <div aria-live="polite" class="flex flex-wrap gap-4 text-sm"><template x-for="total in totals" :key="total.code"><p><b x-text="total.code"></b> · {{ __('Debit') }} <bdi x-text="total.debit"></bdi> · {{ __('Credit') }} <bdi x-text="total.credit"></bdi></p></template></div>
        <x-ui.button type="submit" x-bind:disabled="busy">{{ __('Post entries') }}</x-ui.button>
    </form>
</div>
@endif
