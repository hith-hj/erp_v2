@extends('layouts.central')

@section('title', $plan->name)
@section('heading', $plan->name)

@section('subtitle', __('Changes apply to tenants using this plan and plans that inherit from it.'))

@section('crumbs')
    <li><a href="{{ route('central.plans.index') }}">{{ __('Plans') }}</a></li>
@endsection

@section('actions')
    <x-ui.button :href="route('central.plans.index')" variant="secondary" icon="arrow-left">{{ __('Back') }}</x-ui.button>
@endsection

@section('content')
    <div class="max-w-4xl space-y-6">
        @include('central.plans._form')

        <x-ui.card body-class="space-y-4" :title="__('Fork this template')"
                   :subtitle="__('A deep copy: the same declared limits, features and parent, under a new name and slug.')">
            <p class="mb-4 text-sm text-slate-500 dark:text-slate-400">
                The copy is a sibling of this template, not a child of it — so
                editing this one afterwards will not quietly reprice the fork.
            </p>

            <form method="POST" action="{{ route('central.plans.fork', $plan) }}" class="grid gap-4 sm:grid-cols-2">
                @csrf

                {{-- Prefixed so a failed fork never refills the edit form above. --}}
                <x-ui.input name="fork_name" :label="__('New plan name')"
                            :value="old('fork_name', $plan->name.' (copy)')" required />

                <x-ui.input name="fork_slug" :label="__('New slug')"
                            :value="old('fork_slug', $plan->slug.'-copy')" required />

                <x-ui.button type="submit" variant="secondary" icon="files">{{ __('Fork template') }}</x-ui.button>
            </form>
        </x-ui.card>
    </div>
@endsection