@extends('layouts.tenant')

@section('heading', $resource->label())
@section('crumbs')
    <li><a href="{{ route('tenant.'.$resource->value.'.index') }}">{{ $resource->label() }}</a></li>
@endsection

@section('content')
    <div class="mx-auto max-w-5xl space-y-5">
    @include('tenant.reference-data.intro', ['title' => $record ? __('Edit record') : __('Create record')])
    <x-ui.card :title="__('Record details')" :subtitle="__('Give this record a clear name and a consistent code.')">
        <form method="POST" action="{{ $record ? route('tenant.'.$resource->value.'.update', $record->id) : route('tenant.'.$resource->value.'.store') }}" class="space-y-6">
            @csrf
            @if ($record)
                @method('PUT')
                <input type="hidden" name="version" value="{{ $record->version }}">
            @endif
            <div class="grid gap-5 sm:grid-cols-2">
            <x-ui.input name="name" :label="__('Name')" :value="old('name', $record?->name)" maxlength="255" required />
            @if ($resource !== \App\Enums\ReferenceResource::ACCOUNT_TYPES)
                <x-ui.input name="code" :label="__('Code')" :value="old('code', $record?->code)" maxlength="32" required />
            @endif
            </div>
            @if ($resource === \App\Enums\ReferenceResource::CURRENCIES && ! $record)
                <x-ui.input name="rate_to_default" :label="__('Rate to default')" value="1" inputmode="decimal" :hint="__('Units of default currency per one unit. The first currency must have a rate of 1.')" required />
            @endif
            @if ($resource === \App\Enums\ReferenceResource::PARTNERS)
                <x-ui.select name="is_active" :label="__('Status')" :options="[1 => __('Active'), 0 => __('Inactive')]" :value="old('is_active', $record ? (int) $record->is_active : 1)" />
                <fieldset class="rounded-xl border border-slate-200 p-4 dark:border-slate-700">
                    <legend class="px-2 text-sm font-semibold">{{ __('Partner types') }}</legend>
                    <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ($types as $type)
                        <label class="flex cursor-pointer items-center gap-3 rounded-lg bg-slate-50 p-3 text-sm dark:bg-slate-800">
                            <input type="checkbox" name="type_ids[]" value="{{ $type->id }}" @checked(in_array($type->id, old('type_ids', $record?->types->modelKeys() ?? []), true))>
                            {{ $type->name }}
                        </label>
                    @endforeach
                    </div>
                    @if ($types->isEmpty()) <p>{{ __('Create a partner type before adding partners.') }}</p> @endif
                    @error('type_ids') <p class="text-red-600">{{ $message }}</p> @enderror
                    @error('type_ids.*') <p class="text-red-600">{{ $message }}</p> @enderror
                </fieldset>
                <div class="border-t border-slate-200 pt-5 dark:border-slate-800"><h2 class="mb-4 text-sm font-semibold">{{ __('Contact information') }}</h2>
                <div class="grid gap-5 sm:grid-cols-2">
                @foreach (['first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email', 'phone' => 'Phone', 'tax_number' => 'Tax number'] as $field => $label)
                    <x-ui.input :name="'details['.$field.']'" :id="'detail-'.$field" :label="__($label)" :type="$field === 'email' ? 'email' : 'text'" :value="old('details.'.$field, $record?->details?->{$field})" :error="$errors->first('details.'.$field)" />
                @endforeach
                </div></div>
                <div class="grid gap-5 sm:grid-cols-2">
                <x-ui.textarea name="details[address]" :label="__('Address')" :value="old('details.address', $record?->details?->address)" :error="$errors->first('details.address')" />
                <x-ui.textarea name="details[notes]" :label="__('Notes')" :value="old('details.notes', $record?->details?->notes)" :error="$errors->first('details.notes')" />
                </div>
            @endif
            <div class="flex flex-wrap justify-end gap-2 border-t border-slate-200 pt-5 dark:border-slate-800">
                <x-ui.button type="submit">{{ __('Save') }}</x-ui.button>
                <x-ui.button :href="route('tenant.'.$resource->value.'.index')" variant="secondary">{{ __('Cancel') }}</x-ui.button>
            </div>
        </form>
    </x-ui.card>
    </div>
@endsection
