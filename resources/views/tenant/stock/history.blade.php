<x-ui.table>
            <x-slot:toolbar>@include('tenant.inventories.history-filter', ['searchLabel' => __('Search movement reasons')])</x-slot:toolbar>
            <x-slot:head><tr>
                <x-ui.table.heading>{{ __('Movement') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Material') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Inventory') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Quantity') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Reason / reference') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Actions') }}</x-ui.table.heading>
            </tr></x-slot:head>
            @forelse ($movements as $movement)
                <x-ui.table.row>
                    <x-ui.table.cell>
                        <x-ui.badge :tone="match ($movement->kind) {'receipt' => 'success', 'withdrawal' => 'warning', 'transfer' => 'info', default => 'neutral'}">{{ __(['receipt' => 'Receipt', 'withdrawal' => 'Withdrawal', 'transfer' => 'Transfer', 'reversal' => 'Reversal'][$movement->kind]) }}</x-ui.badge>
                        <span class="mt-1 block whitespace-nowrap text-xs text-slate-500">{{ workspace_datetime($movement->created_at, 'Y-m-d H:i') }}</span>
                        @if ($movement->reversal)<span class="mt-1 block text-xs text-slate-500">{{ __('Reversed') }}</span>@endif
                        @if ($movement->reverses_id)<span class="mt-1 block font-mono text-xs text-slate-500" dir="ltr">{{ $movement->reverses_id }}</span>@endif
                    </x-ui.table.cell>
                    <x-ui.table.cell class="font-semibold">{{ $movement->material?->name }}</x-ui.table.cell>
                    <x-ui.table.cell>{{ $movement->inventory?->name }}@if ($movement->destination)<span class="block text-xs text-slate-500">{{ __('To') }} {{ $movement->destination->name }}</span>@endif</x-ui.table.cell>
                    <x-ui.table.cell><span dir="ltr" class="font-mono font-semibold tabular-nums">{{ display_decimal($movement->entered_quantity) }} {{ $movement->unit?->code }}</span><span class="mt-1 block text-xs text-slate-500" dir="ltr">{{ __('Normalized quantity') }}: {{ display_decimal($movement->quantity) }} {{ $movement->defaultUnit?->code }}</span><span class="mt-1 block text-xs text-slate-500">{{ __('Rate') }}: {{ display_decimal($movement->conversion_rate) }}</span></x-ui.table.cell>
                    <x-ui.table.cell><span class="block max-w-xs whitespace-pre-wrap break-words">{{ $movement->reason }}</span><details class="mt-1 text-xs text-slate-400"><summary class="cursor-pointer">{{ __('Reference') }}</summary><span class="break-all font-mono" dir="ltr">{{ $movement->id }}</span></details></x-ui.table.cell>
                    <x-ui.table.cell>
                        @if (tenant_can('stock.reverse') && $movement->kind !== 'reversal' && ! $movement->reversal)
                            <details><summary class="cursor-pointer text-sm font-medium text-accent">{{ __('Reverse movement') }}</summary>
                                <form method="POST" action="{{ route('tenant.stock.reverse', $movement->id) }}" class="mt-1 flex min-w-56 items-center gap-1.5" data-confirm="{{ __('Reverse this stock movement?') }}">
                                    @csrf
                                    <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::ulid() }}">
                                    <div class="min-w-0 flex-1">
                                        <x-ui.input name="reason" :id="'reason-'.$movement->id" :aria-label="__('Reversal reason')" :placeholder="__('Reversal reason')" required maxlength="500" />
                                    </div>
                                    <x-ui.button type="submit" variant="outline-danger" size="sm">{{ __('Reverse') }}</x-ui.button>
                                </form>
                            </details>
                        @endif
                    </x-ui.table.cell>
                </x-ui.table.row>
            @empty
                <x-ui.table.row><x-ui.table.cell colspan="6"><x-ui.empty-state icon="arrow-left-right" :title="__('No stock movements yet.')" compact /></x-ui.table.cell></x-ui.table.row>
            @endforelse
        </x-ui.table>
        <x-ui.table.pagination :paginator="$movements" />
