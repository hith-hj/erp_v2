<section id="cost-accounts" class="scroll-mt-6 space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
            <span class="grid size-10 place-items-center rounded-xl bg-primary/10 text-accent"><x-ui.icon name="journal-bookmark" /></span>
            <div><h2 class="text-base font-semibold">{{ __('Material cost accounts') }}</h2><x-ui.help :text="__('Cost classifications for this material.')" :label="__('Material cost accounts')" /></div>
            <x-ui.badge tone="neutral">{{ number_format($costAccounts->total()) }}</x-ui.badge>
        </div>
        @if (tenant_can('accounts.create') && $material->is_active)
            <x-ui.button :href="route('tenant.accounts.create', ['material_id' => $material->id])" icon="plus-lg">{{ __('Add cost account') }}</x-ui.button>
        @endif
    </div>
    <p class="text-sm text-slate-500">{{ __('Amounts are expense allocations less reversals, not purchase prices or inventory valuation.') }}</p>
    <x-ui.table>
        <x-slot:head><tr><x-ui.table.heading>{{ __('Account type') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Allocated cost by currency') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Status') }}</x-ui.table.heading><x-ui.table.heading align="end">{{ __('Actions') }}</x-ui.table.heading></tr></x-slot:head>
        @forelse ($costAccounts as $account)
            <x-ui.table.row>
                <x-ui.table.cell class="font-semibold">{{ $account->accountType?->name }}</x-ui.table.cell>
                <x-ui.table.cell>
                    @forelse ($account->currency_balances as $balance)
                        <div dir="ltr" class="tabular-nums">{{ display_money($balance['amount']) }} {{ $balance['code'] }}</div>
                    @empty
                        {{ __('No expense allocations recorded.') }}
                    @endforelse
                </x-ui.table.cell>
                <x-ui.table.cell><x-ui.badge :tone="$account->is_active ? 'success' : 'neutral'">{{ $account->is_active ? __('Active') : __('Inactive') }}</x-ui.badge></x-ui.table.cell>
                <x-ui.table.actions>
                    @if (tenant_can('accounts.update'))<x-ui.table.action :href="route('tenant.accounts.edit', $account->id)" icon="pencil">{{ __('Edit') }}</x-ui.table.action>@endif
                    @if (tenant_can('accounts.delete'))
                        <form method="POST" action="{{ route('tenant.accounts.destroy', $account->id) }}" data-confirm="{{ __('Archive this record?') }}">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $account->version }}"><x-ui.button type="submit" variant="outline-danger" size="sm" icon="archive">{{ __('Archive') }}</x-ui.button></form>
                    @endif
                </x-ui.table.actions>
            </x-ui.table.row>
        @empty
            <x-ui.table.row><x-ui.table.cell colspan="4"><x-ui.empty-state icon="journal-bookmark" :title="__('No cost accounts for this material.')" /></x-ui.table.cell></x-ui.table.row>
        @endforelse
    </x-ui.table>
    <x-ui.table.pagination :paginator="$costAccounts" />
</section>
