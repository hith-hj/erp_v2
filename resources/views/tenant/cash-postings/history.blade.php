<x-ui.table>
            <x-slot:toolbar><x-ui.table.toolbar embedded :page-size="true" :search-label="__('Search posting reasons')" /></x-slot:toolbar>
            <x-slot:head><tr>
                <x-ui.table.heading>{{ __('Created') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Movement') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Cashier') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Amount') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Reason / reference') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Actions') }}</x-ui.table.heading>
            </tr></x-slot:head>
            @forelse ($postings as $posting)
                <x-ui.table.row>
                    <x-ui.table.cell muted>{{ workspace_datetime($posting->created_at, 'Y-m-d H:i') }}</x-ui.table.cell>
                    <x-ui.table.cell>
                        <x-ui.badge :tone="$posting->kind === 'deposit' ? 'success' : ($posting->kind === 'withdrawal' ? 'warning' : 'info')">{{ __(['deposit' => 'Cash deposit', 'withdrawal' => 'Cash withdrawal', 'transfer' => 'Cash transfer', 'reversal' => 'Reversal'][$posting->kind]) }}</x-ui.badge>
                        @if ($posting->reversal)<span class="block text-xs text-slate-500">{{ __('Reversed') }}</span>@endif
                        @if ($posting->reverses_id)<span class="block font-mono text-xs text-slate-500" dir="ltr">{{ $posting->reverses_id }}</span>@endif
                    </x-ui.table.cell>
                    <x-ui.table.cell>{{ $posting->cashier?->name }}@if ($posting->destination)<span class="block text-xs text-slate-500">{{ __('To') }} {{ $posting->destination->name }}</span>@endif</x-ui.table.cell>
                    <x-ui.table.cell><span dir="ltr" class="font-mono text-base font-semibold tabular-nums">{{ display_money($posting->amount) }} {{ $posting->currency_code }}</span></x-ui.table.cell>
                    <x-ui.table.cell><span class="block max-w-xs whitespace-pre-wrap break-words">{{ $posting->reason }}</span><details class="mt-1 text-xs text-slate-400"><summary class="cursor-pointer">{{ __('Reference') }}</summary><span class="font-mono" dir="ltr">{{ $posting->id }}</span></details></x-ui.table.cell>
                    <x-ui.table.cell>
                        @if ($posting->partnerEntry && tenant_can('partners.view') && tenant_can('partner-finance.view'))
                            <a class="text-accent hover:underline" href="{{ route('tenant.partners.show', ['record' => $posting->partnerEntry->partner_id, 'section' => 'partner-ledger']) }}">{{ $posting->partnerEntry->partner->name }} · {{ __('Partner cash ledger') }}</a>
                        @endif
                        @if (! $posting->partnerEntry && tenant_can('cash-postings.reverse') && $posting->kind !== 'reversal' && ! $posting->reversal)
                            <details class="min-w-48"><summary class="cursor-pointer text-sm font-medium text-accent">{{ __('Reverse posting') }}</summary>
                                <form method="POST" action="{{ route('tenant.cash-postings.reverse', $posting->id) }}" class="mt-1 flex min-w-56 items-center gap-1.5" data-confirm="{{ __('Reverse this cash posting?') }}">
                                    @csrf<input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::ulid() }}">
                                    <div class="min-w-0 flex-1">
                                        <x-ui.input name="reason" :id="'reason-'.$posting->id" :aria-label="__('Reversal reason')" :placeholder="__('Reversal reason')" required maxlength="500" />
                                    </div>
                                    <x-ui.button type="submit" variant="outline-danger" size="sm">{{ __('Reverse') }}</x-ui.button>
                                </form>
                            </details>
                        @endif
                    </x-ui.table.cell>
                </x-ui.table.row>
            @empty
                <x-ui.table.row><x-ui.table.cell colspan="6"><x-ui.empty-state icon="cash-stack" :title="__('No cash postings yet.')" compact /></x-ui.table.cell></x-ui.table.row>
            @endforelse
        </x-ui.table>
        <x-ui.table.pagination :paginator="$postings" />
