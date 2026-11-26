@extends('layouts.tenant')

@section('heading', $resource->label())
@section('heading-meta')@include('tenant.reference-data.intro')@endsection
@section('content')
    <div class="mx-auto max-w-5xl space-y-5">
        <form method="GET" class="ui-toolbar rounded-xl bg-white ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800">
            <div class="ui-toolbar-filter">
                <label for="count" class="text-xs text-slate-600 dark:text-slate-400">{{ __('Number of records') }}</label>
                <x-ui.input name="count" type="number" :value="$count" min="1" max="25" class="w-20" required />
            </div>
            <x-ui.button type="submit">{{ __('Prepare rows') }}</x-ui.button>
            <x-ui.help :text="__('Choose the number of records before entering data. All rows are saved together.')" />
        </form>
        <form method="POST" action="{{ route('tenant.'.$resource->value.'.batch-store') }}" class="space-y-4">
            @csrf
            @for ($index = 0; $index < $count; $index++)
                <x-ui.card :title="__('Record').' '.($index + 1)" body-class="grid gap-4 sm:grid-cols-2">

                    <x-ui.input :name="'rows['.$index.'][name]'" :id="'name-'.$index" :label="__('Name')" :value="old('rows.'.$index.'.name')" :error="$errors->first('rows.'.$index.'.name')" required />
                    @if ($resource->hasCode())
                        <x-ui.input :name="'rows['.$index.'][code]'" :id="'code-'.$index" :label="__('Code')" :value="old('rows.'.$index.'.code')" :error="$errors->first('rows.'.$index.'.code')" required />
                    @endif
                    @if ($resource === \App\Enums\ReferenceResource::PARTNERS)
                        <input type="hidden" name="rows[{{ $index }}][is_active]" value="1">
                        <fieldset class="space-y-2 sm:col-span-2">
                            <legend>{{ __('Partner types') }}</legend>
                            @foreach ($types as $type)
                                <label class="inline-flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2 text-sm dark:bg-slate-800">
                                    <input type="checkbox" name="rows[{{ $index }}][type_ids][]" value="{{ $type->id }}" @checked(in_array($type->id, old('rows.'.$index.'.type_ids', []), true))>
                                    {{ $type->name }}
                                </label>
                            @endforeach
                            @error('rows.'.$index.'.type_ids') <p class="text-red-600">{{ $message }}</p> @enderror
                        </fieldset>
                        @foreach (['first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email', 'phone' => 'Phone', 'address' => 'Address', 'tax_number' => 'Tax number', 'notes' => 'Notes'] as $field => $label)
                            <x-ui.input :name="'rows['.$index.'][details]['.$field.']'" :id="'detail-'.$index.'-'.$field" :label="__($label)" :value="old('rows.'.$index.'.details.'.$field)" :error="$errors->first('rows.'.$index.'.details.'.$field)" />
                        @endforeach
                    @endif
                </x-ui.card>
            @endfor
            <x-ui.button type="submit">{{ __('Create records') }}</x-ui.button>
        </form>
    </div>
@endsection
