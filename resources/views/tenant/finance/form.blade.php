@extends('layouts.tenant')
@section('heading', $resource === 'accounts' ? __('Material cost accounts') : __('Cashiers'))
@section('crumbs')
    @if ($contextMaterial)<li><a href="{{ route('tenant.materials.show', $contextMaterial->id) }}#cost-accounts">{{ $contextMaterial->name }}</a></li>@endif
@endsection
@section('content')
    <div class="mx-auto max-w-3xl space-y-5">
        <x-ui.resource-header :title="$record ? __('Edit record') : __('New record')" :description="$resource === 'accounts' ? __('Classify material costs for expenses and manufacturing.') : __('Create a dedicated cash location with its own currency.')" :icon="$resource === 'accounts' ? 'journal-bookmark' : 'safe'" :eyebrow="$resource === 'accounts' ? __('Material cost accounts') : __('Cashiers')" />
        @if (! $record)
            <form method="GET" class="flex items-end gap-3 rounded-xl bg-white p-4 ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800">
                @if ($contextMaterial)<input type="hidden" name="material_id" value="{{ $contextMaterial->id }}">@endif
                <div class="flex-1"><x-ui.input name="reference_search" :label="$resource === 'accounts' ? __('Find account types') : __('Find currencies')" :value="request('reference_search')" :hint="__('Search before entering edits. Selectors show up to 50 materials and 100 reference records.')" /></div>
                <x-ui.button type="submit" variant="secondary">{{ __('Search') }}</x-ui.button>
            </form>
        @endif
        <x-ui.card :title="$record ? __('Edit record') : __('New record')">
            <form method="POST" action="{{ $record ? route('tenant.'.$resource.'.update', $record->id) : route('tenant.'.$resource.'.store') }}" class="space-y-5">
                @csrf
                @if ($record) @method('PUT')<input type="hidden" name="version" value="{{ $record->version }}">@endif
                @if ($resource === 'accounts')
                    <input type="hidden" name="material_id" value="{{ $contextMaterial->id }}"><div class="rounded-xl bg-slate-50 p-4 dark:bg-slate-950"><p class="text-xs text-slate-500">{{ __('Material') }}</p><p class="mt-1 font-semibold">{{ $contextMaterial->name }}</p></div>
                    <x-ui.select name="account_type_id" :label="__('Account type')" :value="$record?->account_type_id" :options="$types->pluck('name', 'id')->all()" required />
                    <p class="text-sm text-slate-500">{{ __('Account material and classification cannot be changed.') }}</p>
                @else
                    <x-ui.input name="name" :label="__('Name')" :value="$record?->name" maxlength="255" required />
                    <x-ui.select name="currency_id" :label="__('Currency')" :value="$record?->currency_id ?? $currencies->firstWhere('default_slot', 1)?->id" :options="$currencies->mapWithKeys(fn ($currency) => [$currency->id => $currency->code.' — '.$currency->name])->all()" required />
                    <p class="text-sm text-slate-500">{{ __('A cashier currency cannot be changed. Create another cashier.') }}</p>
                @endif
                <x-ui.select name="is_active" :label="__('Status')" :value="$record ? (int) $record->is_active : 1" :options="[1 => __('Active'), 0 => __('Inactive')]" />
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800"><x-ui.button :href="$contextMaterial ? route('tenant.materials.show', $contextMaterial->id).'#cost-accounts' : route('tenant.cashiers.index')" variant="secondary">{{ __('Cancel') }}</x-ui.button><x-ui.button type="submit" icon="check-lg">{{ __('Save') }}</x-ui.button></div>
            </form>
        </x-ui.card>
    </div>
@endsection
