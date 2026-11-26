<div class="space-y-4">
    <x-ui.help :label="__('Inventory statistics')" :text="__('Current stock valued at the latest posted purchase price per default unit. Prices use the purchase exchange-rate snapshot and totals stay separate by rate-base currency. This preview does not post accounting entries.')" />
    @if ($missing)
        <p role="status" class="text-sm text-amber-700 dark:text-amber-300">{{ __('Unpriced stock materials: :count. Automatic totals are incomplete.', ['count' => $missing]) }}</p>
    @endif
    <x-ui.card :title="__('Automatic valuation')">
        @forelse ($totals as $currencyId => $amount)
            <p class="tabular-nums"><span dir="ltr">{{ display_money($amount) }} {{ $currencies[$currencyId] ?? $currencyId }}</span></p>
        @empty
            <p>{{ __('No priced stock balances.') }}</p>
        @endforelse
        <p class="mt-2 text-sm text-slate-500">{{ __('Automatic totals cover all matching materials, not only this page.') }}</p>
    </x-ui.card>
    <x-ui.table>
        <x-slot:toolbar>
            <x-ui.table.toolbar embedded :page-size="true" :search-label="__('Find materials')" :reset-url="route('tenant.inventories.show', ['inventory' => $inventory->id, 'tab' => 'statistics', 'section' => 'statistics'])">
                <input type="hidden" name="tab" value="statistics">
                <input type="hidden" name="section" value="statistics">
            </x-ui.table.toolbar>
        </x-slot:toolbar>
        <x-slot:head><tr>
            <x-ui.table.heading>{{ __('Material') }}</x-ui.table.heading>
            <x-ui.table.heading>{{ __('Available quantity') }}</x-ui.table.heading>
            <x-ui.table.heading>{{ __('Default unit') }}</x-ui.table.heading>
            <x-ui.table.heading>{{ __('Last purchase price') }}</x-ui.table.heading>
            <x-ui.table.heading>{{ __('Stock value') }}</x-ui.table.heading>
        </tr></x-slot:head>
        @forelse ($balances as $balance)
            @php($price = $balance->valuation_price)
            <x-ui.table.row>
                <x-ui.table.cell>{{ $balance->material?->name }}</x-ui.table.cell>
                <x-ui.table.cell><span dir="ltr">{{ display_decimal($balance->quantity) }}</span></x-ui.table.cell>
                <x-ui.table.cell>{{ $balance->material?->defaultUnitMapping?->defaultUnit?->code ?? '—' }}</x-ui.table.cell>
                <x-ui.table.cell>
                    @if ($price)<span dir="ltr">{{ display_money($price['price']) }} {{ $currencies[$price['currency_id']] ?? $price['currency_id'] }}</span>
                    @else {{ __('No posted purchase price') }} @endif
                </x-ui.table.cell>
                <x-ui.table.cell>
                    @if ($price)<span dir="ltr">{{ display_money((string) \Brick\Math\BigDecimal::of($balance->quantity)->multipliedBy($price['price'])) }} {{ $currencies[$price['currency_id']] ?? $price['currency_id'] }}</span>
                    @else — @endif
                </x-ui.table.cell>
            </x-ui.table.row>
        @empty
            <x-ui.table.row><x-ui.table.cell colspan="5">{{ __('No materials assigned.') }}</x-ui.table.cell></x-ui.table.row>
        @endforelse
    </x-ui.table>
    <x-ui.table.pagination :paginator="$balances" />
    <x-ui.card :title="__('Manual valuation')">
        <x-ui.help :label="__('Manual valuation')" :text="__('Enter default-unit prices in the selected currency. Values update instantly for this page only; nothing is saved. Changing currency clears entered prices.')" />
        @php($valuationRows = $balances->mapWithKeys(fn ($balance) => [$balance->material_id => ['quantity' => $balance->quantity, 'price' => $balance->manual_price ?? '']])->all())
        <form x-data="inventoryValuation(@js($valuationRows), @js($manualCurrency?->id), @js($manualCurrencies), @js(request('valuation_rate', '1')), @js(\App\Support\MoneyDisplay::precision()))" @submit.prevent method="GET" action="{{ route('tenant.inventories.show', $inventory->id) }}" class="mt-3 space-y-4">
            <input type="hidden" name="tab" value="statistics">
            <input type="hidden" name="section" value="statistics">
            <input type="hidden" name="page" value="{{ $balances->currentPage() }}">
            <input type="hidden" name="per_page" value="{{ $balances->perPage() }}">
            @if (request('search'))<input type="hidden" name="search" value="{{ request('search') }}">@endif
            <div class="grid gap-3 sm:grid-cols-2">
                <x-ui.select name="valuation_currency_id" :label="__('Currency')" :options="$manualCurrencies" :value="$manualCurrency?->id" x-model="currency" @change="changeCurrency()" required />
                <x-ui.input name="valuation_rate" :label="__('Valuation multiplier')" :value="request('valuation_rate', '1')" inputmode="decimal" x-model="rate" required />
            </div>
            <x-ui.table>
                <x-slot:head><tr>
                    <x-ui.table.heading>{{ __('Material') }}</x-ui.table.heading>
                    <x-ui.table.heading>{{ __('Available quantity') }}</x-ui.table.heading>
                    <x-ui.table.heading>{{ __('Unit price') }}</x-ui.table.heading>
                    <x-ui.table.heading>{{ __('Stock value') }}</x-ui.table.heading>
                </tr></x-slot:head>
                @foreach ($balances as $balance)
                    <x-ui.table.row>
                        <x-ui.table.cell>{{ $balance->material?->name }} · {{ $balance->material?->defaultUnitMapping?->defaultUnit?->code ?? '—' }}</x-ui.table.cell>
                        <x-ui.table.cell><span dir="ltr">{{ display_decimal($balance->quantity) }}</span></x-ui.table.cell>
                        <x-ui.table.cell><x-ui.input :name="'prices['.$balance->material_id.']'" :label="__('Unit price').' · '.$balance->material?->name" :value="$balance->manual_price" :x-model="'rows['.json_encode($balance->material_id).'].price'" inputmode="decimal" /></x-ui.table.cell>
                        <x-ui.table.cell><span dir="ltr" x-text="value(@js($balance->material_id)) + ' ' + code">{{ $balance->manual_value === null ? '—' : display_money($balance->manual_value) }} {{ $manualCurrency?->code }}</span></x-ui.table.cell>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
            <p x-cloak x-show="incomplete" role="status" class="text-sm text-amber-700 dark:text-amber-300">{{ __('Manual total is incomplete. Check prices, currency and multiplier.') }}</p>
            <p class="font-semibold">{{ __('Manual total for current page') }}: <span dir="ltr" x-text="total + ' ' + code">{{ display_money((string) $manualTotal) }} {{ $manualCurrency?->code }}</span></p>
            <noscript><x-ui.button type="submit" variant="secondary" icon="calculator">{{ __('Recalculate') }}</x-ui.button></noscript>
        </form>
    </x-ui.card>
</div>
