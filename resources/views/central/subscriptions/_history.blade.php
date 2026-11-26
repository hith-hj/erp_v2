<x-ui.card body-class="space-y-4" :title="__('History')"
                   :subtitle="__('Superseded and cancelled rows are never deleted — this is the record of what was sold.')">
            @if ($history->isEmpty())
                <x-ui.empty-state icon="clock-history" :title="__('No subscription history yet.')" compact />
            @else
                <x-ui.table>
                    <x-slot:head>
                        <tr>
                            <x-ui.table.heading>{{ __('Plan') }}</x-ui.table.heading>
                            <x-ui.table.heading>{{ __('Status') }}</x-ui.table.heading>
                            <x-ui.table.heading>{{ __('Started') }}</x-ui.table.heading>
                            <x-ui.table.heading>{{ __('Ended') }}</x-ui.table.heading>
                        </tr>
                    </x-slot:head>

                    @foreach ($history as $row)
                        <x-ui.table.row>
                            <x-ui.table.cell class="font-medium">{{ $row->plan?->name ?? __('a missing template') }}</x-ui.table.cell>

                            <x-ui.table.cell>
                                <x-ui.badge :tone="match ($row->status->value) {
                                    'active' => 'success',
                                    'grace' => 'warning',
                                    'expired' => 'danger',
                                    default => 'neutral',
                                }">
                                    {{ __($row->status->value) }}
                                </x-ui.badge>
                            </x-ui.table.cell>

                            <x-ui.table.cell muted>{{ $row->starts_at?->translatedFormat('j F Y') ?? '—' }}</x-ui.table.cell>
                            <x-ui.table.cell muted>{{ $row->ends_at?->translatedFormat('j F Y') ?? __('perpetual') }}</x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.card>
