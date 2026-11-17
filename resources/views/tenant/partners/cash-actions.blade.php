@if(tenant_can('partners.view'))
    @if(tenant_can('partner-finance.receive') && tenant_can('cash-postings.deposit'))
        <x-ui.button :href="route('tenant.partner-cash.create', ['kind' => 'receipt', 'partner_id' => $partnerId ?? null, 'cashier_id' => $cashierId ?? null])">{{ __('Receive from partner') }}</x-ui.button>
    @endif
    @if(tenant_can('partner-finance.pay') && tenant_can('cash-postings.withdrawal'))
        <x-ui.button variant="secondary" :href="route('tenant.partner-cash.create', ['kind' => 'payment', 'partner_id' => $partnerId ?? null, 'cashier_id' => $cashierId ?? null])">{{ __('Pay partner') }}</x-ui.button>
    @endif
@endif
