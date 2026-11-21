@extends('layouts.tenant')
@section('heading', $material->name)
@section('subtitle', __('Customer prices'))
@section('crumbs')
    <li><a href="{{ route('tenant.materials.index') }}">{{ __('Materials') }}</a></li>
@endsection

@section('content')
    @php
        $canUpdate = tenant_can('customer-catalogue.update');
    @endphp
    <div class="space-y-4">
        @include('tenant.materials.tabs', ['activeMaterialTab' => 'customer-prices'])
        <x-ui.card :title="__('Customer prices')">
            @if ($currency === null)
                <x-ui.alert type="info">{{ __('Set a default currency before setting customer prices.') }}</x-ui.alert>
            @elseif ($mappings->isEmpty())
                <x-ui.alert type="info">{{ __('Configure units for this material before setting customer prices.') }}</x-ui.alert>
            @else
                @if ($canUpdate)
                    <p class="mb-4 text-sm text-slate-600 dark:text-slate-400">
                        {{ __('Prices are in :currency. Clear a price to remove that unit from the Customers app.', ['currency' => $currency->code]) }}
                    </p>
                @endif
                @error('currency_id')<p class="mb-3 text-sm text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>@enderror
                <div class="space-y-3">
                    @foreach ($mappings as $mapping)
                        @php
                            $price = $mapping->customer_price_currency_id === $currency->id ? $mapping->customer_unit_price : null;
                            $failed = old('mapping_id') === $mapping->id;
                        @endphp
                        @if ($canUpdate)
                            <form method="POST" action="{{ route('tenant.materials.customer-prices.update', [$material->id, $mapping->id]) }}" class="flex flex-wrap items-end gap-3">
                                @csrf @method('PUT')
                                <input type="hidden" name="mapping_id" value="{{ $mapping->id }}">
                                <input type="hidden" name="version" value="{{ $mapping->version }}">
                                <input type="hidden" name="currency_id" value="{{ $currency->id }}">
                                <div class="min-w-40 flex-1">
                                    <x-ui.input name="price" :id="'price-'.$mapping->id" :label="$mapping->unit->name"
                                        :value="$failed ? old('price') : $price" :error="$failed ? $errors->first('price') : ''"
                                        inputmode="decimal" maxlength="25" autocomplete="off" />
                                </div>
                                <x-ui.button type="submit">{{ __('Save') }}</x-ui.button>
                            </form>
                        @else
                            <dl class="flex flex-wrap justify-between gap-3 rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-800">
                                <dt>{{ $mapping->unit->name }}</dt>
                                <dd dir="ltr">{{ $price === null ? '—' : display_money($price).' '.$currency->code }}</dd>
                            </dl>
                        @endif
                    @endforeach
                </div>
            @endif
        </x-ui.card>
    </div>
@endsection
