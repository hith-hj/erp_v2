@extends('layouts.tenant')
@section('heading', __('Stock movements'))
@section('actions')
    @foreach (['receipt' => 'Receive stock', 'withdrawal' => 'Withdraw stock', 'transfer' => 'Transfer stock'] as $kind => $label)
        @if (tenant_can('stock.'.$kind))<x-ui.button :href="route('tenant.stock.create', ['kind' => $kind])" :variant="$kind === 'receipt' ? 'primary' : 'secondary'">{{ __($label) }}</x-ui.button>@endif
    @endforeach
@endsection
@section('content')
    <div class="space-y-5">
        <x-ui.card :title="__('Traceable stock history')" :subtitle="__('Entered units, conversion factors, and normalized quantities are preserved. Corrections create a linked reversal.')" />
        <x-ui.table.toolbar>
            @foreach (['inventory_id', 'material_id'] as $filter)
                @if (request($filter))<input type="hidden" name="{{ $filter }}" value="{{ request($filter) }}">@endif
            @endforeach
        </x-ui.table.toolbar>
        <x-ui.table>
            <x-slot:head><tr>
                <x-ui.table.heading>{{ __('Created') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Movement') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Material') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Inventory') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Entered quantity') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Normalized quantity') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Reason / reference') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Actions') }}</x-ui.table.heading>
            </tr></x-slot:head>
            @forelse ($movements as $movement)
                <x-ui.table.row>
                    <x-ui.table.cell muted>{{ $movement->created_at?->format('Y-m-d H:i') }}</x-ui.table.cell>
                    <x-ui.table.cell>
                        <x-ui.badge :tone="match ($movement->kind) {'receipt' => 'success', 'withdrawal' => 'warning', 'transfer' => 'info', default => 'neutral'}">{{ __(['receipt' => 'Receipt', 'withdrawal' => 'Withdrawal', 'transfer' => 'Transfer', 'reversal' => 'Reversal'][$movement->kind]) }}</x-ui.badge>
                        @if ($movement->reversal)<span class="mt-1 block text-xs text-slate-500">{{ __('Reversed') }}</span>@endif
                        @if ($movement->reverses_id)<span class="mt-1 block font-mono text-xs text-slate-500" dir="ltr">{{ $movement->reverses_id }}</span>@endif
                    </x-ui.table.cell>
                    <x-ui.table.cell class="font-semibold">{{ $movement->material?->name }}</x-ui.table.cell>
                    <x-ui.table.cell>{{ $movement->inventory?->name }}@if ($movement->destination)<span class="block text-xs text-slate-500">{{ __('To') }} {{ $movement->destination->name }}</span>@endif</x-ui.table.cell>
                    <x-ui.table.cell><span dir="ltr" class="font-mono">{{ $movement->entered_quantity }} {{ $movement->unit?->code }}</span></x-ui.table.cell>
                    <x-ui.table.cell><span dir="ltr" class="font-mono">{{ $movement->quantity }} {{ $movement->defaultUnit?->code }}</span><span class="mt-1 block text-xs text-slate-500">{{ __('Rate') }}: {{ $movement->conversion_rate }}</span></x-ui.table.cell>
                    <x-ui.table.cell><span class="block max-w-xs whitespace-pre-wrap break-words">{{ $movement->reason }}</span><span class="mt-1 block font-mono text-xs text-slate-400" dir="ltr">{{ $movement->id }}</span></x-ui.table.cell>
                    <x-ui.table.cell>
                        @if (tenant_can('stock.reverse') && $movement->kind !== 'reversal' && ! $movement->reversal)
                            <details class="min-w-48"><summary class="cursor-pointer text-sm font-medium text-accent">{{ __('Reverse movement') }}</summary>
                                <form method="POST" action="{{ route('tenant.stock.reverse', $movement->id) }}" class="mt-3 space-y-3" data-confirm="{{ __('Reverse this stock movement?') }}">
                                    @csrf
                                    <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::ulid() }}">
                                    <x-ui.input name="reason" :id="'reason-'.$movement->id" :label="__('Reversal reason')" required maxlength="500" />
                                    <x-ui.button type="submit" variant="outline-danger" size="sm">{{ __('Reverse movement') }}</x-ui.button>
                                </form>
                            </details>
                        @endif
                    </x-ui.table.cell>
                </x-ui.table.row>
            @empty
                <x-ui.table.row><x-ui.table.cell colspan="8"><x-ui.empty-state icon="arrow-left-right" :title="__('No stock movements yet.')" /></x-ui.table.cell></x-ui.table.row>
            @endforelse
        </x-ui.table>
        <x-ui.table.pagination :paginator="$movements" />
    </div>
@endsection
