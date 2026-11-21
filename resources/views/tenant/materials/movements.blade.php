<x-ui.card :title="__('Stock movements')">
    <x-ui.table>
        <x-slot:head>
            <tr>
                <x-ui.table.heading>{{ __('Date') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Type') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Inventory') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Destination inventory') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Quantity') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Reason / reference') }}</x-ui.table.heading>
            </tr>
        </x-slot:head>
        @forelse ($movements as $movement)
            @php
                $type = match (true) {
                    $movement->trade_kind === 'purchase' => __('Purchase'),
                    $movement->trade_kind === 'sale' => __('Sale'),
                    $movement->returned_trade_kind === 'purchase' => __('Purchase return'),
                    $movement->returned_trade_kind === 'sale' => __('Sale return'),
                    $movement->reversed_production_line_id !== null => __('Production reversal'),
                    $movement->production_line_id !== null => $movement->kind === 'receipt' ? __('Production output') : __('Production consumption'),
                    default => __(ucfirst($movement->kind)),
                };
            @endphp
            <x-ui.table.row>
                <x-ui.table.cell><span class="whitespace-nowrap tabular-nums" dir="ltr">{{ workspace_datetime($movement->created_at, 'Y-m-d H:i') }}</span></x-ui.table.cell>
                <x-ui.table.cell>{{ $type }}</x-ui.table.cell>
                <x-ui.table.cell>{{ $movement->inventory?->name ?? '—' }}</x-ui.table.cell>
                <x-ui.table.cell>{{ $movement->destination?->name ?? '—' }}</x-ui.table.cell>
                <x-ui.table.cell><span class="whitespace-nowrap tabular-nums" dir="ltr">{{ $movement->quantity }} {{ $movement->defaultUnit?->code }}</span></x-ui.table.cell>
                <x-ui.table.cell class="min-w-36 break-words">{{ $movement->reason ?: '—' }}</x-ui.table.cell>
            </x-ui.table.row>
        @empty
            <x-ui.table.row>
                <x-ui.table.cell colspan="6"><x-ui.empty-state icon="arrow-left-right" :title="__('No stock movements yet.')" /></x-ui.table.cell>
            </x-ui.table.row>
        @endforelse
    </x-ui.table>
    @if ($movements->hasPages())
        <div class="mt-4"><x-ui.table.pagination :paginator="$movements" /></div>
    @endif
</x-ui.card>
