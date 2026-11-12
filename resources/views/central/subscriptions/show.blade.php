@extends('layouts.central')

@section('title', __('Subscription'))
@section('heading', __('Subscription'))

@section('subtitle', $tenant->name)

@section('crumbs')
    <li><a href="{{ route('central.tenants.index') }}">{{ __('Tenants') }}</a></li>
    <li><a href="{{ route('central.tenants.show', $tenant) }}">{{ $tenant->name }}</a></li>
@endsection

@section('actions')
    <x-ui.button :href="route('central.tenants.show', $tenant)" variant="secondary" icon="arrow-left">{{ __('Back to tenant') }}</x-ui.button>
@endsection

@section('content')
    @php
        $statusTone = match ($subscription?->status?->value) {
            'active' => 'success',
            'grace' => 'warning',
            'expired' => 'danger',
            default => 'neutral',
        };
        $sections = ['overview' => 'Effective entitlements', 'plan' => 'Change plan', 'adjustments' => 'Extensions', 'history' => 'History'];
        if ($subscription === null) {
            $sections['plan'] = 'Bind to a plan';
            unset($sections['adjustments']);
        }
        $requestedSection = old('_subscription_section');
        $initialSection = is_string($requestedSection) && array_key_exists($requestedSection, $sections)
            ? $requestedSection : ($subscription === null ? 'plan' : 'overview');
    @endphp

@php
            // Array access, not `old('features.…')`: feature keys are dotted, and
            // dot notation would look for a nested path that does not exist.
            $oldLimits = is_array(old('limits')) ? old('limits') : [];
            $oldFeatures = is_array(old('features')) ? old('features') : [];

            $overrides = $subscription?->overrides_json ?? [];
            $featureOverrides = $subscription?->feature_overrides_json ?? [];

            $limitKeyOptions = collect($limitKeys)->mapWithKeys(
                fn ($limit): array => [$limit->value => $limit->label()]
            )->all();
            $featureKeyOptions = array_combine($featureKeys, $featureKeys);
        @endphp

    <div class="space-y-6" x-data="{ section: @js($initialSection),
        selectSection(value) {
            this.section = value;
            window.history.replaceState(null, '', '#' + value);
        }
    }" x-init="
        const legacy = { 'subscription-section-0': 'overview', 'subscription-section-1': 'overview', 'subscription-section-2': 'plan', 'subscription-section-3': 'adjustments', 'subscription-section-4': 'history' };
        const hash = window.location.hash.slice(1);
        const target = legacy[hash] || hash;
        if (!@js($errors->any()) && @js(array_keys($sections)).includes(target)) section = target;
    ">
        @include('central.subscriptions._summary')

        <nav aria-label="{{ __('Subscription') }}" class="flex flex-wrap gap-1 rounded-xl bg-slate-100 p-1.5 dark:bg-slate-800/70">
            @foreach ($sections as $key => $label)
                <button type="button" id="subscription-nav-{{ $key }}"
                        @click="selectSection(@js($key))"
                        :aria-pressed="(section === @js($key)).toString()"
                        aria-controls="subscription-panel-{{ $key }}"
                        :class="section === @js($key) ? 'bg-white text-primary shadow-sm dark:bg-slate-900 dark:text-indigo-300' : 'text-slate-500 hover:text-slate-900 dark:text-slate-400 dark:hover:text-slate-100'"
                        class="min-h-10 flex-1 rounded-lg px-4 py-2 text-sm font-semibold transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary sm:flex-none">
                    {{ __($label) }}
                </button>
            @endforeach
        </nav>

        @foreach ($sections as $key => $label)
            <section id="subscription-panel-{{ $key }}" aria-labelledby="subscription-nav-{{ $key }}"
                     x-show="section === @js($key)" x-cloak class="space-y-6">
                @include('central.subscriptions._'.$key)
            </section>
        @endforeach
    </div>
@endsection
