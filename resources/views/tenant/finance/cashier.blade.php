@extends('layouts.tenant')
@section('heading', $cashier->name)
@section('subtitle', __('Cashier workspace'))
@section('crumbs')<li><a href="{{ route('tenant.cashiers.index') }}">{{ __('Cashiers') }}</a></li>@endsection
@section('actions')
    <x-ui.button :href="route('tenant.cashiers.index')" variant="secondary" icon="arrow-return-left">{{ __('Cashiers') }}</x-ui.button>
    @if (tenant_can('cashiers.update'))<x-ui.button :href="route('tenant.cashiers.edit', $cashier->id)" variant="secondary" icon="pencil">{{ __('Edit cashier') }}</x-ui.button>@endif
@endsection
@section('content')
    <div class="space-y-6">
        <x-ui.resource-header :title="$cashier->name" :description="__('Review this cashier’s balance and cash history in one place.')" icon="safe" :eyebrow="__('Cashier workspace')">
            <x-ui.badge :tone="$cashier->is_active ? 'success' : 'neutral'">{{ $cashier->is_active ? __('Active') : __('Inactive') }}</x-ui.badge>
            @if ($cashier->is_default)<x-ui.badge tone="info" icon="star-fill">{{ __('Default cashier') }}</x-ui.badge>@endif
            <x-slot:actions>
                @if ($cashier->is_active)
                    @include('tenant.partners.cash-actions', ['cashierId' => $cashier->id])
                    @foreach (['deposit' => ['Cash deposit', 'plus-circle'], 'withdrawal' => ['Cash withdrawal', 'dash-circle'], 'transfer' => ['Cash transfer', 'arrow-left-right']] as $kind => [$label, $icon])
                        @if (tenant_can('cash-postings.'.$kind))<x-ui.button :href="route('tenant.cash-postings.create', ['kind' => $kind, 'cashier_id' => $cashier->id])" :variant="$kind === 'deposit' ? 'primary' : 'secondary'" :icon="$icon">{{ __($label) }}</x-ui.button>@endif
                    @endforeach
                @endif
            </x-slot:actions>
        </x-ui.resource-header>
        @php
            $recordSections = ['details' => ['Record details', 'safe']];
            if ($postings !== null) $recordSections['history'] = ['Cash history', 'clock-history'];
            if (tenant_can('cashiers.set-default') || tenant_can('cashiers.delete')) $recordSections['maintenance'] = ['Record maintenance', 'gear'];
        @endphp
        <x-ui.record-tabs :sections="$recordSections">
<x-ui.record-panel name="details">
        <div class="grid gap-4 sm:grid-cols-3">
            @if ($canViewBalance)<x-ui.metric :label="__('Available balance')" :value="display_money($cashier->balance).' '.$cashier->currency?->code" icon="wallet2" :hint="__('In this cashier’s currency')" />@endif
            <x-ui.metric :label="__('Currency')" :value="$cashier->currency?->name ?? '—'" :hint="$cashier->currency?->code" icon="currency-exchange" />
            <x-ui.metric :label="__('Last updated')" :value="workspace_datetime($cashier->updated_at, 'Y-m-d H:i')" icon="calendar3" />
        </div>

</x-ui.record-panel>
@if ($postings !== null)
<x-ui.record-panel name="history">
        @if ($postings !== null)
            <div class="flex items-center gap-3"><span class="grid size-10 place-items-center rounded-xl bg-primary/10 text-accent"><x-ui.icon name="clock-history" /></span><div><h2 class="text-base font-semibold">{{ __('Cash history') }}</h2><x-ui.help :text="__('Deposits, withdrawals, transfers and reversals for this cashier.')" /></div><x-ui.badge tone="neutral">{{ number_format($postings->total()) }}</x-ui.badge></div>
            <x-ui.table.toolbar :search-label="__('Search posting reasons')" />
            @include('tenant.cash-postings.history')
        @else
            <x-ui.card :title="__('Cash history')"><p class="text-sm text-slate-500">{{ __('Your role does not include cash history access.') }}</p></x-ui.card>
        @endif

</x-ui.record-panel>
@endif
@if (isset($recordSections['maintenance']))
<x-ui.record-panel name="maintenance">
        @if (tenant_can('cashiers.set-default') || tenant_can('cashiers.delete'))
            <x-ui.card :title="__('Record maintenance')"><div class="flex flex-wrap gap-3">
                @if (tenant_can('cashiers.set-default') && ! $cashier->is_default && $cashier->is_active)<form method="POST" action="{{ route('tenant.cashiers.set-default', $cashier->id) }}">@csrf @method('PATCH')<input type="hidden" name="version" value="{{ $cashier->version }}"><x-ui.button type="submit" variant="secondary" icon="star">{{ __('Set default') }}</x-ui.button></form>@endif
                @if (tenant_can('cashiers.delete'))<form method="POST" action="{{ route('tenant.cashiers.destroy', $cashier->id) }}" data-confirm="{{ __('Archive this record?') }}">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $cashier->version }}"><x-ui.button type="submit" variant="outline-danger" icon="archive">{{ __('Archive') }}</x-ui.button></form>@endif
            </div></x-ui.card>
        @endif

</x-ui.record-panel>
@endif
</x-ui.record-tabs>
    </div>
@endsection
