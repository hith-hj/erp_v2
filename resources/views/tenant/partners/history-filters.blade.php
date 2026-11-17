<form method="GET" class="grid gap-3 sm:grid-cols-5 items-end">
    <input type="hidden" name="section" value="{{ $section }}">
    <x-ui.input name="from" type="date" :label="__('From')" :value="request('from')" />
    <x-ui.input name="to" type="date" :label="__('To')" :value="request('to')" />
    <x-ui.select name="currency_id" :label="__('Currency')" :options="$partnerFinance['currencies']" :value="request('currency_id')" :placeholder="__('All currencies')" />
    <x-ui.select name="role" :label="__('Partner role')" :options="['customer' => __('Customer'), 'vendor' => __('Vendor')]" :value="request('role')" :placeholder="__('All types')" />
    <x-ui.button type="submit">{{ __('Filter') }}</x-ui.button>
</form>
