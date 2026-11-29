<div class="lg:col-span-3">
    <x-ui.input name="name" :id="'price-name-'.($priceCard?->id ?? 'new')" :label="__('Name')" :value="$priceCard?->name" required maxlength="255" />
</div>
<div class="lg:col-span-3">
    <x-ui.select name="unit_id" :id="'price-unit-'.($priceCard?->id ?? 'new')" :label="__('Unit')" :options="$units" :value="$priceCard?->unit_id" required />
</div>
<div class="lg:col-span-2">
    <x-ui.input name="price" :id="'price-value-'.($priceCard?->id ?? 'new')" :label="__('Unit price')" :value="$priceCard?->price" inputmode="decimal" required />
</div>
<div class="lg:col-span-2">
    <x-ui.select name="currency_id" :id="'price-currency-'.($priceCard?->id ?? 'new')" :label="__('Currency')" :options="$currencies" :value="$priceCard?->currency_id" required />
</div>
<div class="lg:col-span-2">
    <x-ui.select name="is_active" :id="'price-active-'.($priceCard?->id ?? 'new')" :label="__('Status')" :options="[1 => __('Active'), 0 => __('Inactive')]" :value="$priceCard ? (int) $priceCard->is_active : 1" required />
</div>
