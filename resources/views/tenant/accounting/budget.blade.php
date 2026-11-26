@extends('layouts.tenant')
@section('heading', __('Financial position').' · '.$record->cutoff)
@section('print-filters')
    <p>
        @if (isset($record->report['profit_loss']['start'])) {{ __('Period start') }} <bdi>{{ $record->report['profit_loss']['start'] }}</bdi> · @endif
        {{ __('Cutoff') }} <bdi>{{ $record->cutoff }}</bdi> · {{ __('Currency') }} <bdi>{{ $record->report['currency'] }}</bdi>
    </p>
@endsection
@section('actions')
    <x-ui.button variant="secondary" :href="route('tenant.budgets.index')">{{ __('Saved reports') }}</x-ui.button>
    @if(tenant_can('budgets.export'))<x-ui.button variant="secondary" :href="route('tenant.budgets.export', $record->id)">{{ __('Export CSV') }}</x-ui.button><x-ui.button variant="secondary" onclick="window.print()">{{ __('Print') }}</x-ui.button>@endif
@endsection
@section('content')
<div class="space-y-4">
    <x-ui.record-tabs :sections="['position' => ['Financial position', 'bar-chart'], 'profit-loss' => ['Profit and loss', 'graph-up'], 'assumptions' => ['Report inputs', 'info-circle'], ...(tenant_can('budgets.delete') ? ['maintenance' => ['Record maintenance', 'gear']] : [])]">
    <x-ui.record-panel name="position">
        <x-ui.table><x-slot:head><tr><x-ui.table.heading>{{ __('Component') }}</x-ui.table.heading><x-ui.table.heading>{{ $record->report['currency'] }}</x-ui.table.heading></tr></x-slot:head>
            @foreach($record->report['sections'] as $key => $amount)<x-ui.table.row><x-ui.table.cell>{{ __(\App\Services\Accounting\AccountingRules::SECTIONS[$key]) }}</x-ui.table.cell><x-ui.table.cell>{{ display_money($amount) }}</x-ui.table.cell></x-ui.table.row>@endforeach
            @foreach(['assets' => 'Total assets', 'liabilities' => 'Total liabilities', 'net_assets' => 'Net assets', 'residual' => 'Net assets less contributed capital'] as $key => $label)<x-ui.table.row><x-ui.table.cell><strong>{{ __($label) }}</strong></x-ui.table.cell><x-ui.table.cell>{{ display_money($record->report[$key]) }}</x-ui.table.cell></x-ui.table.row>@endforeach
        </x-ui.table>
    </x-ui.record-panel>
    <x-ui.record-panel name="profit-loss">
        @if(isset($record->report['profit_loss']))
            @php($profitLoss = $record->report['profit_loss'])
            <p>{{ __('Period start') }}: {{ $profitLoss['start'] }} · {{ __('Cutoff') }}: {{ $profitLoss['end'] }}</p>
            @if(isset($profitLoss['opening_inventory_valuation']))
                @php($opening = $profitLoss['opening_inventory_valuation'])
                <x-ui.card :title="__('Opening inventory valuation')">
                    <p>{{ __('Cutoff') }}: {{ $opening['cutoff'] }} · {{ __(\App\Services\Accounting\AccountingRules::VALUATION_METHODS[$opening['method']]) }}</p>
                    <p>{{ display_money($opening['total']) }} {{ $record->report['currency'] }}</p>
                    @if(!empty($opening['materials']))
                        <x-ui.table><x-slot:head><tr><x-ui.table.heading>{{ __('Material') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Quantity') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Unit price') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Opening inventory value') }}</x-ui.table.heading></tr></x-slot:head>
                            @foreach($opening['materials'] as $material)
                                <x-ui.table.row><x-ui.table.cell>{{ $material['name'] }}</x-ui.table.cell><x-ui.table.cell>{{ display_decimal($material['quantity']) }} {{ $material['unit_code'] }}</x-ui.table.cell><x-ui.table.cell>{{ display_money($material['unit_price']) }} {{ $record->report['currency'] }}</x-ui.table.cell><x-ui.table.cell>{{ display_money($material['value']) }} {{ $record->report['currency'] }}</x-ui.table.cell></x-ui.table.row>
                            @endforeach
                        </x-ui.table>
                    @endif
                </x-ui.card>
            @endif
            <x-ui.help :text="__('Cost of goods sold = opening inventory + net purchases - closing inventory. Net profit = net sales - cost of goods sold - net expenses. Expenses reflect recorded payments less recoveries; allocations, capital and settlement payments are excluded. Inventory values must include raw materials, work in progress and finished goods on a consistent basis. Unrecorded accruals and other income or costs are not included.')" />
            @if(\Brick\Math\BigDecimal::of($profitLoss['sections']['cost_of_goods_sold'])->isNegative())
                <p role="alert" class="text-amber-700 dark:text-amber-300">{{ __('Closing inventory exceeds opening inventory plus net purchases. Review inventory values and non-purchase stock movements before relying on this profit figure.') }}</p>
            @endif
            <x-ui.table><x-slot:head><tr><x-ui.table.heading>{{ __('Component') }}</x-ui.table.heading><x-ui.table.heading>{{ $record->report['currency'] }}</x-ui.table.heading></tr></x-slot:head>
                @foreach(\App\Services\Accounting\AccountingRules::PROFIT_LOSS as $key => $label)
                    <x-ui.table.row><x-ui.table.cell>{{ __($label) }}</x-ui.table.cell><x-ui.table.cell>{{ display_money($profitLoss['sections'][$key]) }}</x-ui.table.cell></x-ui.table.row>
                @endforeach
            </x-ui.table>
            <x-ui.table><x-slot:head><tr><x-ui.table.heading>{{ __('Component') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Original amount') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Exchange rate') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Reporting amount') }}</x-ui.table.heading></tr></x-slot:head>
                @foreach($profitLoss['breakdown'] as $row)
                    <x-ui.table.row><x-ui.table.cell>{{ __(\App\Services\Accounting\AccountingRules::PROFIT_LOSS[$row['section']]) }}</x-ui.table.cell><x-ui.table.cell>{{ display_money($row['amount']) }} {{ $row['currency'] }}</x-ui.table.cell><x-ui.table.cell>{{ display_decimal($row['rate']) }}</x-ui.table.cell><x-ui.table.cell>{{ display_money($row['converted']) }} {{ $record->report['currency'] }}</x-ui.table.cell></x-ui.table.row>
                @endforeach
            </x-ui.table>
        @else
            <p>{{ __('This saved report predates period profit and loss. Build a new report with a period start and opening inventory value.') }}</p>
        @endif
    </x-ui.record-panel>
    <x-ui.record-panel name="assumptions">
        <x-ui.card :title="__('Inventory valuation basis')">
            <p>{{ __(\App\Services\Accounting\AccountingRules::VALUATION_METHODS[$record->inputs['valuation_method'] ?? 'manual']) }}</p>
            @if(!empty($record->inputs['valuation_note']))<p>{{ $record->inputs['valuation_note'] }}</p>@endif
            <p>{{ $record->report['generated_at'] }}</p>
        </x-ui.card>
        @if(!empty($record->report['inventory_valuation']['materials']))
            <x-ui.table><x-slot:head><tr><x-ui.table.heading>{{ __('Material') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Quantity') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Unit price') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Inventory valuation') }}</x-ui.table.heading></tr></x-slot:head>
                @foreach($record->report['inventory_valuation']['materials'] as $material)
                    <x-ui.table.row><x-ui.table.cell>{{ $material['name'] }}</x-ui.table.cell><x-ui.table.cell>{{ display_decimal($material['quantity']) }} {{ $material['unit_code'] }}</x-ui.table.cell><x-ui.table.cell>{{ display_money($material['unit_price']) }} {{ $record->report['currency'] }}</x-ui.table.cell><x-ui.table.cell>{{ display_money($material['value']) }} {{ $record->report['currency'] }}</x-ui.table.cell></x-ui.table.row>
                @endforeach
            </x-ui.table>
        @endif
        <x-ui.table><x-slot:head><tr><x-ui.table.heading>{{ __('Component') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Original amount') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Exchange rate') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Reporting amount') }}</x-ui.table.heading></tr></x-slot:head>
            @foreach($record->report['breakdown'] as $row)<x-ui.table.row><x-ui.table.cell>{{ __(\App\Services\Accounting\AccountingRules::SECTIONS[$row['section']]) }}</x-ui.table.cell><x-ui.table.cell>{{ display_money($row['amount']) }} {{ $row['currency'] }}</x-ui.table.cell><x-ui.table.cell>{{ display_decimal($row['rate']) }}</x-ui.table.cell><x-ui.table.cell>{{ display_money($row['converted']) }} {{ $record->report['currency'] }}</x-ui.table.cell></x-ui.table.row>@endforeach
        </x-ui.table>
    </x-ui.record-panel>
    @if(tenant_can('budgets.delete'))<x-ui.record-panel name="maintenance">
        <form method="POST" action="{{ route('tenant.budgets.destroy', $record->id) }}" data-confirm="{{ __('Delete this saved report?') }}">
            @csrf @method('DELETE')<input type="hidden" name="version" value="{{ $record->version }}"><x-ui.button type="submit" variant="danger">{{ __('Delete saved report') }}</x-ui.button>
        </form>
    </x-ui.record-panel>@endif
    </x-ui.record-tabs>
</div>
@endsection
