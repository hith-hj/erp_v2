<div class="space-y-5" x-data="{ valuationMode: @js(request('valuation_mode') === 'manual' || request()->has('prices') || request()->filled('valuation_currency_id') ? 'manual' : 'automatic') }">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3 dark:border-slate-800">
        <div role="tablist" aria-label="{{ __('Inventory statistics') }}" class="inline-flex rounded-lg bg-slate-100 p-1 dark:bg-slate-800 print:hidden">
            @foreach(['automatic' => 'Automatic valuation', 'manual' => 'Manual valuation'] as $mode => $label)
                <button type="button" id="valuation-tab-{{ $mode }}" role="tab" aria-controls="valuation-panel-{{ $mode }}"
                        :aria-selected="valuationMode === '{{ $mode }}'" :tabindex="valuationMode === '{{ $mode }}' ? 0 : -1"
                        @click="valuationMode = '{{ $mode }}'"
                        @keydown.arrow-right.prevent="valuationMode = valuationMode === 'automatic' ? 'manual' : 'automatic'; $nextTick(() => document.getElementById('valuation-tab-' + valuationMode).focus())"
                        @keydown.arrow-left.prevent="valuationMode = valuationMode === 'automatic' ? 'manual' : 'automatic'; $nextTick(() => document.getElementById('valuation-tab-' + valuationMode).focus())"
                        :class="valuationMode === '{{ $mode }}' ? 'bg-white text-accent shadow-sm dark:bg-slate-700' : 'text-slate-500 dark:text-slate-400'"
                        class="rounded-md px-4 py-2 text-sm font-semibold">{{ __($label) }}</button>
            @endforeach
        </div>
        <span class="text-sm text-slate-500 dark:text-slate-400">{{ __('Quantity basis') }} · {{ __('Material default unit') }}</span>
    </div>
    {{-- <x-ui.table.toolbar :page-size="true" :search-label="__('Find materials')" :reset-url="route('tenant.inventories.show', ['inventory' => $inventory->id, 'tab' => 'statistics', 'section' => 'statistics'])">
        <input type="hidden" name="tab" value="statistics">
        <input type="hidden" name="section" value="statistics">
        <input type="hidden" name="valuation_mode" :value="valuationMode">
    </x-ui.table.toolbar> --}}
    <section id="valuation-panel-automatic" role="tabpanel" aria-labelledby="valuation-tab-automatic" x-show="valuationMode === 'automatic'" class="space-y-4">
    <div class="flex items-center justify-between gap-3">
        <h2 class="font-semibold">{{ __('Automatic valuation') }}</h2>
    <x-ui.help :label="__('Inventory statistics')" :text="__('Current stock valued at the latest posted purchase price per default unit. Prices use the purchase exchange-rate snapshot and totals stay separate by rate-base currency. This preview does not post accounting entries.')" />
    </div>
    @if ($missing)
        <p role="status" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-950/30 dark:text-amber-200">{{ __('Unpriced stock materials: :count. Automatic totals are incomplete.', ['count' => $missing]) }}</p>
    @endif
    <div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
        @forelse ($totals as $currencyId => $amount)
            <div class="rounded-xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <p class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ __('Stock value') }} · {{ $currencies[$currencyId] ?? $currencyId }}</p>
                <p class="mt-2 text-2xl font-semibold tabular-nums"><bdi>{{ display_money($amount) }}</bdi></p>
            </div>
        @empty
            <div class="rounded-xl border border-dashed border-slate-300 p-5 text-sm text-slate-500 dark:border-slate-700">{{ __('No priced stock balances.') }}</div>
        @endforelse
    </div>
    <div class="flex items-center gap-1 text-sm text-slate-500 dark:text-slate-400">
        {{ __('Stock balances') }}
        <x-ui.help :label="__('Automatic valuation')" :text="__('Automatic totals cover all matching materials, not only this page.')" />
    </div>
    <x-ui.table>

        <x-slot:head><tr>
            <x-ui.table.heading>{{ __('Material') }}</x-ui.table.heading>
            <x-ui.table.heading align="end">{{ __('Available quantity') }}</x-ui.table.heading>
            <x-ui.table.heading>{{ __('Default unit') }}</x-ui.table.heading>
            <x-ui.table.heading align="end">{{ __('Last purchase price') }}</x-ui.table.heading>
            <x-ui.table.heading align="end">{{ __('Stock value') }}</x-ui.table.heading>
        </tr></x-slot:head>
        @forelse ($balances as $balance)
            @php($price = $balance->valuation_price)
            <x-ui.table.row>
                <x-ui.table.cell><span class="font-medium">{{ $balance->material?->name }}</span></x-ui.table.cell>
                <x-ui.table.cell numeric><bdi>{{ display_decimal($balance->quantity) }}</bdi></x-ui.table.cell>
                <x-ui.table.cell><x-ui.badge tone="neutral">{{ $balance->material?->defaultUnitMapping?->defaultUnit?->code ?? '—' }}</x-ui.badge></x-ui.table.cell>
                <x-ui.table.cell class="text-end tabular-nums">
                    @if ($price)<span dir="ltr">{{ display_money($price['price']) }} {{ $currencies[$price['currency_id']] ?? $price['currency_id'] }}</span>
                    @else {{ __('No posted purchase price') }} @endif
                </x-ui.table.cell>
                <x-ui.table.cell class="text-end tabular-nums">
                    @if ($price)<span dir="ltr">{{ display_money((string) \Brick\Math\BigDecimal::of($balance->quantity)->multipliedBy($price['price'])) }} {{ $currencies[$price['currency_id']] ?? $price['currency_id'] }}</span>
                    @else — @endif
                </x-ui.table.cell>
            </x-ui.table.row>
        @empty
            <x-ui.table.row><x-ui.table.cell colspan="5">{{ __('No materials assigned.') }}</x-ui.table.cell></x-ui.table.row>
        @endforelse
    </x-ui.table>
    </section>
    <section id="valuation-panel-manual" role="tabpanel" aria-labelledby="valuation-tab-manual" x-show="valuationMode === 'manual'" x-cloak class="space-y-4">
    <div class="flex items-center justify-between gap-3"><h2 class="font-semibold">{{ __('Manual valuation') }}</h2>
        <x-ui.help :label="__('Manual valuation')" :text="__('Enter default-unit prices in the selected currency. Values update instantly for this page only; nothing is saved. Changing currency clears entered prices.')" />
    </div>
        @php($valuationRows = $balances->mapWithKeys(fn ($balance) => [$balance->material_id => ['quantity' => $balance->quantity, 'price' => $balance->manual_price ?? '']])->all())
        <form x-data="inventoryValuation(@js($valuationRows), @js($manualCurrency?->id), @js($manualCurrencies), @js(request('valuation_rate', '1')), @js(\App\Support\MoneyDisplay::precision()))" @submit.prevent method="GET" action="{{ route('tenant.inventories.show', $inventory->id) }}" class="mt-3 space-y-4">
            <input type="hidden" name="tab" value="statistics">
            <input type="hidden" name="section" value="statistics">
            <input type="hidden" name="page" value="{{ $balances->currentPage() }}">
            <input type="hidden" name="per_page" value="{{ $balances->perPage() }}">
            @if (request('search'))<input type="hidden" name="search" value="{{ request('search') }}">@endif
            <div class="grid gap-4 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900 sm:grid-cols-2">
                <x-ui.select name="valuation_currency_id" :label="__('Currency')" :options="$manualCurrencies" :value="$manualCurrency?->id" x-model="currency" @change="changeCurrency()" required />
                <x-ui.input name="valuation_rate" :label="__('Valuation multiplier')" :value="request('valuation_rate', '1')" inputmode="decimal" x-model="rate" required />
            </div>
            <x-ui.table>
                <x-slot:head><tr>
                    <x-ui.table.heading>{{ __('Material') }}</x-ui.table.heading>
                    <x-ui.table.heading>{{ __('Available quantity') }}</x-ui.table.heading>
                    <x-ui.table.heading align="end">{{ __('Unit price') }}</x-ui.table.heading>
                    <x-ui.table.heading>{{ __('Stock value') }}</x-ui.table.heading>
                </tr></x-slot:head>
                @foreach ($balances as $balance)
                    <x-ui.table.row>
                        <x-ui.table.cell><span class="block font-medium">{{ $balance->material?->name }}</span><span class="text-xs text-slate-500 dark:text-slate-400">{{ $balance->material?->defaultUnitMapping?->defaultUnit?->code ?? '—' }}</span></x-ui.table.cell>
                        <x-ui.table.cell numeric><bdi>{{ display_decimal($balance->quantity) }}</bdi></x-ui.table.cell>
                        <x-ui.table.cell><x-ui.input :name="'prices['.$balance->material_id.']'" :aria-label="__('Unit price').' · '.$balance->material?->name" :value="$balance->manual_price" :x-model="'rows['.json_encode($balance->material_id).'].price'" inputmode="decimal" /></x-ui.table.cell>
                        <x-ui.table.cell numeric><span dir="ltr" x-text="value(@js($balance->material_id)) + ' ' + code">{{ $balance->manual_value === null ? '—' : display_money($balance->manual_value) }} {{ $manualCurrency?->code }}</span></x-ui.table.cell>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
            <p x-cloak x-show="incomplete" role="status" class="text-sm text-amber-700 dark:text-amber-300">{{ __('Manual total is incomplete. Check prices, currency and multiplier.') }}</p>
            <p class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-primary/20 bg-primary/5 px-5 py-4 font-semibold">{{ __('Manual total for current page') }} <span class="text-xl tabular-nums" dir="ltr" x-text="total + ' ' + code">{{ display_money((string) $manualTotal) }} {{ $manualCurrency?->code }}</span></p>
            <noscript><x-ui.button type="submit" variant="secondary" icon="calculator">{{ __('Recalculate') }}</x-ui.button></noscript>
        </form>
    </section>
    <x-ui.table.pagination :paginator="$balances" />
</div>
