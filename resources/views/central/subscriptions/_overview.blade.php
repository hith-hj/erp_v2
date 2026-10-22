<x-ui.card body-class="space-y-4" :title="__('Effective entitlements')"
                   :subtitle="__('Compare plan limits with the allowances available to this tenant.')">
            @if ($limitRows === [])
                <x-ui.empty-state icon="infinity" :title="__('Nothing is capped for this tenant.')" compact />
            @else
                <x-ui.table>
                    <x-slot:head>
                        <tr>
                            <x-ui.table.heading>{{ __('Limit') }}</x-ui.table.heading>
                            <x-ui.table.heading align="end">{{ __('Template') }}</x-ui.table.heading>
                            <x-ui.table.heading align="end">{{ __('Override') }}</x-ui.table.heading>
                            <x-ui.table.heading align="end">{{ __('Extensions') }}</x-ui.table.heading>
                            <x-ui.table.heading align="end">{{ __('Effective') }}</x-ui.table.heading>
                        </tr>
                    </x-slot:head>

                    @foreach ($limitRows as $row)
                        <x-ui.table.row>
                            <x-ui.table.cell>
                                <span class="font-medium">{{ $row['label'] }}</span>
                                <span class="block font-mono text-xs text-slate-500 dark:text-slate-400">{{ $row['key'] }}</span>
                            </x-ui.table.cell>

                            <x-ui.table.cell numeric muted>{{ $row['template'] ?? '—' }}</x-ui.table.cell>
                            <x-ui.table.cell numeric>{{ $row['override'] ?? '—' }}</x-ui.table.cell>
                            <x-ui.table.cell numeric>{{ $row['delta'] > 0 ? '+'.$row['delta'] : '—' }}</x-ui.table.cell>
                            <x-ui.table.cell numeric class="font-semibold">
                                {{ $row['effective'] ?? __('unbounded') }}
                            </x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.card>
