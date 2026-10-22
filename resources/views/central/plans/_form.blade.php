{{--
    Shared by `plans.create` and `plans.edit`.

    Expects: $plan (null on create), $limitKeys (PlanLimit[]), $featureKeys
    (string[]), $catalogue (Feature[]), $parentOptions (array<string,string>).

    Two details here are load-bearing, and both are easy to "simplify" into a
    bug:

      * Fields are prefilled from the template's **own** declarations, never
        from `Plan::limit()` — which follows inheritance. Prefilling with the
        resolved value would silently freeze the parent's numbers into the child
        the first time anybody pressed Save.

      * `old()` is read through array access rather than dot notation. Feature
        keys are dotted (`reporting.export`), so `old('features.reporting.export')`
        would look for a nested input path that does not exist and quietly lose
        the admin's own submission after a validation error.
--}}
@php
    $isEdit = $plan !== null;

    $oldLimits = is_array(old('limits')) ? old('limits') : [];
    $oldFeatures = is_array(old('features')) ? old('features') : [];

    $declaredLimits = $plan?->limits() ?? [];
    $declaredFeatures = $plan?->features() ?? [];
@endphp

<form method="POST"
      action="{{ $isEdit ? route('central.plans.update', $plan) : route('central.plans.store') }}"
      class="space-y-6">
    @csrf

    @if ($isEdit)
        @method('PUT')

        {{--
            Optimistic locking: the version this form was rendered with.
            `saveWithVersion()` refuses the write if the row moved in the
            meantime, which is the only thing stopping two admins from silently
            overwriting each other's limits.
        --}}
        <input type="hidden" name="version" value="{{ $plan->version }}">
    @endif

    <x-ui.card body-class="space-y-4" :title="__('Identity')" :subtitle="__('How this template is named and referred to.')">
        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.input name="name" :label="__('Name')" :value="old('name', $plan?->name)"
                        :hint="__('A display label — two templates may share one.')" required />

            @if ($isEdit)
                <div class="w-full">
                    <span class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">{{ __('Slug') }}</span>
                    <p class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 font-mono text-sm dark:border-slate-700 dark:bg-slate-800">
                        {{ $plan->slug }}
                    </p>
                    <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ __('The stable handle. It never changes, so links and scripts keep working.') }}</p>
                </div>
            @else
                <x-ui.input name="slug" :label="__('Slug')" :value="old('slug')"
                            :hint="__('Lowercase and dash separated, e.g. enterprise-eu.')" required />
            @endif
        </div>

        <x-ui.textarea name="description" :label="__('Description')" rows="3"
                       :value="old('description', $plan?->description)" />

        <x-ui.select name="parent_id" :label="__('Parent template')"
                     :placeholder="__('No parent — this template declares everything itself')"
                     :options="$parentOptions" :selected="old('parent_id', $plan?->parent_id)"
                     :hint="__('A regional or tiered variant restates only what it changes.')" />
    </x-ui.card>

    <x-ui.card body-class="space-y-4" :title="__('Limits')"
               :subtitle="__('Leave a limit blank to inherit it. A blank is not zero — it is silence.')">
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ($limitKeys as $limit)
                <x-ui.input
                    :name="'limits['.$limit->value.']'"
                    :label="__($limit->value)"
                    type="number"
                    min="0"
                    step="1"
                    :value="$oldLimits[$limit->value] ?? $declaredLimits[$limit->value] ?? ''"
                    :hint="isset($declaredLimits[$limit->value]) ? null : __('inherited')"
                />
            @endforeach
        </div>
    </x-ui.card>

    <x-ui.card body-class="space-y-4" :title="__('Features')"
               :subtitle="__('What this template grants. Inherit keeps whatever the parent decided.')">
        @if ($featureKeys === [])
            <x-ui.alert type="info">{{ __('No features are defined yet, so there is nothing to grant.') }}</x-ui.alert>

            <x-ui.button :href="route('central.features.create')" variant="secondary" size="sm" class="mt-3">{{ __('Add one to the catalogue') }}</x-ui.button>
        @else
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach ($featureKeys as $key)
                    @php
                        $declared = $declaredFeatures[$key] ?? null;
                        $current = $oldFeatures[$key]
                            ?? ($declared === null ? '' : (($declared['enabled'] ?? false) ? '1' : '0'));
                    @endphp

                    <x-ui.select
                        :name="'features['.$key.']'"
                        :id="'feature-'.str_replace('.', '-', $key)"
                        :label="$key"
                        :selected="$current"
                        :options="['' => __('Inherit'), '1' => __('Grant'), '0' => __('Deny')]"
                    />
                @endforeach
            </div>
        @endif
    </x-ui.card>

    <x-ui.card body-class="space-y-4" :title="__('Availability')">
        <div class="flex flex-wrap gap-6">
            <x-ui.checkbox name="is_active" value="1" :label="__('Selectable for new tenants')"
                           :checked="old('is_active', $isEdit ? $plan->is_active : true)" />

            <x-ui.checkbox name="is_system_default" value="1" :label="__('System default')"
                           :checked="old('is_system_default', $isEdit ? $plan->is_system_default : false)" />

            <p class="self-center text-xs text-slate-500 dark:text-slate-400">
                The system default is what `tenant:create` and the provisioning
                form fall back to when no plan is chosen.
            </p>
        </div>
    </x-ui.card>

    <div class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
        <x-ui.button type="submit" icon="check-lg">
            {{ __($isEdit ? 'Save changes' : 'Create plan') }}
        </x-ui.button>
        <x-ui.button :href="route('central.plans.index')" variant="secondary">{{ __('Cancel') }}</x-ui.button>
    </div>
</form>