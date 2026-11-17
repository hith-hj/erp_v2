@extends('layouts.tenant')

@section('heading', $record->name)
@section('crumbs')
    <li><a href="{{ route('tenant.'.$resource->value.'.index') }}">{{ $resource->label() }}</a></li>
@endsection
@section('actions')
    @if (tenant_can($resource->value.'.update'))
        <x-ui.button :href="route('tenant.'.$resource->value.'.edit', $record->id)">{{ __('Edit') }}</x-ui.button>
    @endif
@endsection

@section('content')
    <div class="mx-auto max-w-5xl space-y-5">
        @if ($resource !== \App\Enums\ReferenceResource::PARTNERS)
            @include('tenant.reference-data.intro', ['title' => $record->name])
        @endif
        @php
            $recordSections = ['details' => ['Record details', 'info-circle']];
            if ($unitMaterials !== null) $recordSections['materials'] = ['Default unit by material', 'boxes'];
            if ($resource === \App\Enums\ReferenceResource::CURRENCIES && ! $record->is_default && (tenant_can('currencies.change-rate') || tenant_can('currencies.set-default'))) $recordSections['rates'] = ['Currency rates', 'currency-exchange'];
            if ($partnerFinance !== null) {
                $recordSections['financial'] = ['Financial position', 'currency-exchange'];
                $recordSections['partner-ledger'] = ['Partner cash ledger', 'cash-stack'];
                if ($partnerFinance['documents'] !== null) {
                    $recordSections['documents'] = ['Trade documents', 'files'];
                    $recordSections['payments'] = ['Payments and returns', 'receipt'];
                }
            }
            if (tenant_can($resource->value.'.delete')) $recordSections['maintenance'] = ['Record maintenance', 'gear'];
        @endphp
        <x-ui.record-tabs :sections="$recordSections">
            @if ($partnerFinance !== null) @include('tenant.partners.finance') @endif
            @if ($unitMaterials !== null)
                <x-ui.record-panel name="materials">
                    @include('tenant.reference-data.unit-materials')
                </x-ui.record-panel>
            @endif
<x-ui.record-panel name="details">
        <x-ui.card :title="__('Record details')" :subtitle="$resource === \App\Enums\ReferenceResource::PARTNERS ? $resource->description() : null">
            <dl class="grid gap-x-8 gap-y-5 sm:grid-cols-2">
                <div><dt class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ __('Name') }}</dt><dd class="mt-1 break-words text-sm font-semibold">{{ $record->name }}</dd></div>
                @if ($resource->hasCode())
                    <div><dt class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ __('Code') }}</dt><dd class="mt-1 break-words text-sm font-semibold">{{ $record->code }}</dd></div>
                @endif
                @if ($resource === \App\Enums\ReferenceResource::PARTNERS)
                    <div><dt class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ __('Status') }}</dt><dd class="mt-1 break-words text-sm font-semibold">{{ $record->is_active ? __('Active') : __('Inactive') }}</dd></div>
                    <div><dt class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ __('Partner types') }}</dt><dd class="mt-1 break-words text-sm font-semibold">{{ $record->types->pluck('name')->join(', ') }}</dd></div>

                @endif
                @if ($resource === \App\Enums\ReferenceResource::CURRENCIES)
                    <div><dt class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ __('Rate to default') }}</dt><dd class="mt-1 break-words text-sm font-semibold">{{ display_decimal($record->rate_to_default) }}</dd></div>
                    <div><dt class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ __('Default') }}</dt><dd class="mt-1 break-words text-sm font-semibold">@if ($record->is_default)<x-ui.badge tone="success" icon="star-fill">{{ __('Default') }}</x-ui.badge>@else{{ __('No') }}@endif</dd></div>
                @endif
            </dl>
            @if ($resource === \App\Enums\ReferenceResource::PARTNERS)
                <div class="mt-5 border-t border-slate-200 pt-5 dark:border-slate-800">
                    <h3 class="mb-4 text-sm font-semibold">{{ __('Contact details') }}</h3>
                    <dl class="grid gap-4 text-sm sm:grid-cols-2">
                        @foreach (['first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email', 'phone' => 'Phone', 'address' => 'Address', 'tax_number' => 'Tax number', 'notes' => 'Notes'] as $field => $label)
                        <div><dt class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ __($label) }}</dt><dd class="mt-1 break-words text-sm font-semibold">{{ $record->details?->{$field} ?: '—' }}</dd></div>
                        @endforeach
                    </dl>
                </div>
            @endif
        </x-ui.card>
</x-ui.record-panel>
@if (isset($recordSections['rates']))
<x-ui.record-panel name="rates">

        @if ($resource === \App\Enums\ReferenceResource::CURRENCIES)
            @if (tenant_can('currencies.change-rate') && ! $record->is_default)
                <x-ui.card :title="__('Change rate')">
                    <form method="POST" action="{{ route('tenant.currencies.change-rate', $record->id) }}" class="space-y-3">
                        @csrf @method('PATCH')
                        <input type="hidden" name="version" value="{{ $record->version }}">
                        <x-ui.input name="rate_to_default" :label="__('Rate to default')" :value="$record->rate_to_default" inputmode="decimal" required />
                        <x-ui.button type="submit">{{ __('Change rate') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
            @if (tenant_can('currencies.set-default') && ! $record->is_default)
                <x-ui.card :title="__('Set default currency')">
                    <form method="POST" action="{{ route('tenant.currencies.set-default', $record->id) }}" class="space-y-3">
                        @csrf @method('PATCH')
                        <x-ui.help :text="__('Enter replacement rates relative to the new default currency. Historical amounts are not recalculated.')" />
                        @error('rates') <p class="text-red-600">{{ $message }}</p> @enderror
                        @foreach ($currencies as $currency)
                            <input type="hidden" name="rates[{{ $currency->id }}][version]" value="{{ $currency->version }}">
                            <x-ui.input :name="'rates['.$currency->id.'][rate]'" :id="'rate-'.$currency->id" :label="$currency->name.' ('.$currency->code.')'" :value="old('rates.'.$currency->id.'.rate', $currency->id === $record->id ? '1' : '')" :error="$errors->first('rates.'.$currency->id.'.rate')" inputmode="decimal" required />
                        @endforeach
                        <x-ui.button type="submit">{{ __('Set default currency') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
        @endif

</x-ui.record-panel>
@endif
@if (isset($recordSections['maintenance']))
<x-ui.record-panel name="maintenance">
        @if (tenant_can($resource->value.'.delete'))
            <form class="rounded-xl border border-red-200 bg-red-50/50 p-5 dark:border-red-900 dark:bg-red-950/20" method="POST" action="{{ route('tenant.'.$resource->value.'.destroy', $record->id) }}" data-confirm="{{ __('Archive record :name?', ['name' => $record->name]) }}">
                @csrf @method('DELETE')
                <input type="hidden" name="version" value="{{ $record->version }}">
                @error('record') <p class="text-red-600">{{ $message }}</p> @enderror
                <x-ui.button type="submit" variant="danger">{{ __('Archive') }}</x-ui.button>
            </form>
        @endif

</x-ui.record-panel>
@endif
</x-ui.record-tabs>
    </div>
@endsection
