<section class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-base font-semibold">{{ __('Material expense allocations') }}</h2>
    </div>
    <x-ui.help :label="__('Material expense allocations')" :text="__('Amounts are expense allocations less reversals, not purchase prices or inventory valuation.')" />
    <x-ui.table>
        <x-slot:head><tr><x-ui.table.heading>{{ __('Expense category') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Allocated cost by currency') }}</x-ui.table.heading></tr></x-slot:head>
        @forelse ($materialCosts as $cost)
            <x-ui.table.row>
                <x-ui.table.cell>{{ $cost['name'] }}</x-ui.table.cell>
                <x-ui.table.cell>@foreach ($cost['currencies'] as $balance)<div dir="ltr">{{ display_money($balance['amount']) }} {{ $balance['code'] }}</div>@endforeach</x-ui.table.cell>
            </x-ui.table.row>
        @empty
            <x-ui.table.row><x-ui.table.cell colspan="2">{{ __('No expense allocations recorded.') }}</x-ui.table.cell></x-ui.table.row>
        @endforelse
    </x-ui.table>
    @if (tenant_can('accounting.allocate') && $material->is_active)
        <x-ui.card :title="__('Expense allocation')">
            @if ($allocationExpenses->isEmpty())
                <p role="status" class="mb-3 text-sm text-amber-700 dark:text-amber-300">{{ __('No expense categories exist in this operational database. Add a category before posting an expense entry.') }}</p>
                @if (tenant_can('expenses.create'))<x-ui.button :href="route('tenant.expenses.create')" variant="secondary">{{ __('Add expense category') }}</x-ui.button>@endif
            @endif
            <form method="POST" action="{{ route('tenant.materials.expenses.store', $material->id) }}" class="space-y-4">
                @csrf
                <input type="hidden" name="_material_tab" value="costs">
                <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::ulid()) }}">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.select name="expense_id" :label="__('Expense category')" :options="$allocationExpenses" :placeholder="__('Select')" required />
                    <x-ui.select name="currency_id" :label="__('Currency')" :options="$allocationCurrencies->pluck('code', 'id')" :value="$allocationCurrencies->firstWhere('default_slot', 1)?->id" required />
                    <x-ui.input name="amount" :label="__('Amount')" :value="old('amount')" inputmode="decimal" required />
                </div>
                <x-ui.textarea name="reason" :label="__('Reason')" :value="old('reason')" required maxlength="500" />
                <x-ui.button type="submit" icon="plus-lg" :disabled="$allocationExpenses->isEmpty()">{{ __('Post entry') }}</x-ui.button>
            </form>
        </x-ui.card>
    @endif
</section>
