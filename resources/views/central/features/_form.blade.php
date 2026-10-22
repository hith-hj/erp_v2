{{--
    Shared by `features.create` and `features.edit`.

    Expects: $feature (null on create), $typeOptions (array<string,string>).
--}}
@php
    $isEdit = $feature !== null;
@endphp

<form method="POST"
      action="{{ $isEdit ? route('central.features.update', $feature) : route('central.features.store') }}"
      class="max-w-4xl space-y-6">
    @csrf

    @if ($isEdit)
        @method('PUT')
    @endif

    <x-ui.card body-class="space-y-4" :title="__('Feature')"
               :subtitle="__('The key is the identity: it is what a plan grant and a subscription extension reference.')">
        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.input name="key" :label="__('Key')" :value="old('key', $feature?->key)"
                        :hint="__('Dotted namespaces, e.g. reporting.export.')" required />

            <x-ui.input name="name" :label="__('Name')" :value="old('name', $feature?->name)" required />
        </div>

        <x-ui.textarea name="description" :label="__('Description')" rows="3"
                       :value="old('description', $feature?->description)" />

        <x-ui.select name="type" :label="__('Type')" :options="$typeOptions"
                     :selected="old('type', $feature?->type ?? 'bool')" />
    </x-ui.card>

    <div class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <x-ui.button type="submit" icon="check-lg">
            {{ __($isEdit ? 'Save changes' : 'Create feature') }}
        </x-ui.button>
        <x-ui.button :href="route('central.features.index')" variant="secondary">{{ __('Cancel') }}</x-ui.button>
    </div>
</form>