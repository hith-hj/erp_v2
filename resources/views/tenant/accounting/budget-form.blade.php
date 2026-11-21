@extends('layouts.tenant')
@section('heading', __('Build position report'))
@section('actions')<x-ui.button variant="secondary" :href="route('tenant.budgets.index')">{{ __('Financial position') }}</x-ui.button>@endsection
@section('content')
<div class="max-w-7xl mx-auto space-y-4">
    <p>{{ __('Financial position at cutoff and profit or loss for the selected period.') }}</p>
    <x-ui.card :title="__('Report inputs')">
    <form method="POST" action="{{ route('tenant.budgets.store') }}" class="grid grid-cols-1 md:grid-cols-2 gap-4 items-start" x-data="{ valuationMethod: @js(old('valuation_method', 'last')), openingMethod: @js(old('opening_valuation_method', old('valuation_method', 'last') === 'manual' ? 'manual' : 'same')) }" x-effect="if (valuationMethod === 'manual' && openingMethod !== 'manual') openingMethod = 'manual'">
        @csrf<input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::ulid()) }}">
        <x-ui.input name="period_start" type="date" :label="__('Period start')" :value="old('period_start', \App\Support\WorkspaceTime::now()->startOfYear()->toDateString())" :max="\App\Support\WorkspaceTime::now()->toDateString()" required />
        <x-ui.input name="cutoff" type="date" :label="__('Cutoff')" :value="old('cutoff', \App\Support\WorkspaceTime::now()->toDateString())" :max="\App\Support\WorkspaceTime::now()->toDateString()" required />
        <x-ui.select name="currency_id" :label="__('Reporting currency')" :options="$currencies->reject(fn ($c) => $c->trashed())->pluck('code','id')" :value="old('currency_id', $currencies->firstWhere('default_slot', 1)?->id)" required />
        <x-ui.select name="valuation_method" :hint="__('Last price uses the latest posted purchase unit price. Average price is weighted by purchased quantity. Both use stock and purchases through the cutoff, normalized units and the report exchange rates. Materials without purchase prices require manual valuation.')" :label="__('Inventory valuation method')" :options="collect(\App\Services\Accounting\AccountingRules::VALUATION_METHODS)->map(fn ($label) => __($label))" :value="old('valuation_method', 'last')" x-model="valuationMethod" required />
        <div x-show="valuationMethod === 'manual'">
            <x-ui.input name="inventory_value" :hint="__('Enter the total inventory value at the cutoff in reporting currency, including raw materials, work in progress and finished goods. Use a consistent basis with opening inventory.')" :label="__('Inventory valuation')" :value="old('inventory_value', '0')" inputmode="decimal" x-bind:disabled="valuationMethod !== 'manual'" x-bind:required="valuationMethod === 'manual'" />
        </div>
        <x-ui.select name="opening_valuation_method" :hint="__('Automatic opening inventory uses the selected last or average price method with stock and posted purchases through the day before the period starts, using the report exchange rates. Choose manual opening valuation to enter your own total. Manual closing valuation also requires manual opening valuation.')" :label="__('Opening inventory valuation')" :options="['same' => __('Use the same automatic valuation method'), 'manual' => __('Manual valuation')]" :value="old('opening_valuation_method', old('valuation_method', 'last') === 'manual' ? 'manual' : 'same')" x-model="openingMethod" required />
        <div x-show="openingMethod === 'manual'">
            <x-ui.input name="opening_inventory_value" :hint="__('Opening and closing inventory must include raw materials, work in progress and finished goods on a consistent basis. Manual amounts are in reporting currency; enter 0 only when there is no opening inventory.')" :label="__('Opening inventory value')" :value="old('opening_inventory_value')" inputmode="decimal" x-bind:disabled="openingMethod !== 'manual'" x-bind:required="openingMethod === 'manual'" />
        </div>
        <x-ui.textarea name="valuation_note" :hint="__('Explain the inventory valuation basis. Required for manual closing valuation; optional for automatic valuation.')" :label="__('Inventory valuation basis')" :value="old('valuation_note')" x-bind:required="valuationMethod === 'manual'" maxlength="500" rows="1" />        
        @error('rates')<p class="md:col-span-2 text-red-600">{{ $message }}</p>@enderror
        <div class="md:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach($currencies as $currency)
                <x-ui.input :hint="__('Enter reporting currency units per one unit of each currency. Use 1 for the reporting currency. Rates are report assumptions, not changes to configured currencies.')" :name="'rates['.$currency->id.']'" :id="'rate-'.$currency->id" :label="$currency->name.' · '.$currency->code" :value="old('rates.'.$currency->id, $currency->rate_to_default)" :error="$errors->first('rates.'.$currency->id)" inputmode="decimal" required />
            @endforeach
        </div>
        <div class="md:col-span-2"><x-ui.button type="submit">{{ __('Save position report') }}</x-ui.button></div>
    </form>
    </x-ui.card>
</div>
@endsection
