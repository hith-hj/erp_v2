@props(['resource'])
@can($resource.'.export')
    <x-ui.help :text="__('CSV exports catalogue metadata. Use stock balances and financial reports for quantities and balances. Printing includes the current page.')" />
    <x-ui.button variant="secondary" :href="route('tenant.'.$resource.'.export', request()->only('search', 'type'))">{{ __('Export CSV') }}</x-ui.button>
    <x-ui.button variant="secondary" onclick="window.print()">{{ __('Print current page') }}</x-ui.button>
@endcan
