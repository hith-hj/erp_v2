@extends('layouts.tenant')
@section('heading', __(\App\Services\Accounting\AccountingRules::LABELS[$kind]))
@section('actions')<x-ui.button variant="secondary" :href="route('tenant.accounting.index')">{{ __('Accounting') }}</x-ui.button>@endsection
@section('content')
<div class="max-w-4xl mx-auto space-y-4">
    <form method="GET" class="flex items-end gap-3"><input type="hidden" name="kind" value="{{ $kind }}"><x-ui.input name="search" :label="__('Search reference choices')" :value="request('search')" /><x-ui.button type="submit">{{ __('Search') }}</x-ui.button></form>
    @if(str_starts_with($kind, 'capital-') && !$capital)
        <p class="text-red-600">{{ __('Configure capital before recording contributions or withdrawals.') }}</p>
    @endif
    <x-ui.card :title="__('Entry details')">
        @if (!str_starts_with($kind, 'capital-') && $expenses->isEmpty())
            <div role="status" class="mb-4 space-y-2 rounded-lg border border-amber-300 p-3 text-sm dark:border-amber-700">
                <p>{{ request()->filled('search') ? __('No expense categories match your search. Clear the search or add a category.') : __('No expense categories exist in this operational database. Add a category before posting an expense entry.') }}</p>
                @if (request()->filled('search'))
                    <x-ui.button :href="route('tenant.accounting.create', ['kind' => $kind])" variant="secondary">{{ __('Clear') }}</x-ui.button>
                @endif
                @if (tenant_can('expenses.create'))
                    <x-ui.button :href="route('tenant.expenses.create')" variant="secondary" icon="plus-lg">{{ __('Add expense category') }}</x-ui.button>
                @endif
            </div>
        @endif
        <form method="POST" action="{{ route('tenant.accounting.store') }}" class="space-y-4">
            @csrf<input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::ulid()) }}">
            @if (str_starts_with($kind, 'capital-'))<x-ui.input name="contributor_name" :label="__('Contributor')" :value="old('contributor_name')" required maxlength="255" />@endif
            @if(!str_starts_with($kind, 'capital-'))<x-ui.select name="expense_id" :label="__('Expense category')" :options="$expenses" :placeholder="__('Select')" required />@endif
            @if($kind === 'allocation')
                <x-ui.select name="material_id" :label="__('Material')" :options="$materials" :value="request('material_id')" :placeholder="__('Select')" required />
            @else
                <x-ui.select name="cashier_id" :label="__('Cashier')" :options="$cashiers->mapWithKeys(fn ($c) => [$c->id => $c->name.' · '.$c->currency->code])" :placeholder="__('Select')" required />
            @endif
            <x-ui.select name="currency_id" :label="__('Currency')" :options="$currencies->pluck('code','id')" :placeholder="__('Select')" :hint="__('Cash entries must use the selected cashier currency.')" required />
            <x-ui.input name="amount" :label="__('Amount')" :value="old('amount')" inputmode="decimal" required />
            <x-ui.textarea name="reason" :label="__('Reason')" :value="old('reason')" required maxlength="500" />
            <x-ui.button type="submit">{{ __('Post entry') }}</x-ui.button>
        </form>
    </x-ui.card>
</div>
@endsection
