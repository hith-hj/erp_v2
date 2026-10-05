@extends('layouts.central')

@section('heading', $plan->name)

@section('subtitle', 'Saving reprices every tenant bound to this template — and every tenant bound to one of its descendants.')

@section('crumbs')
    <li><a href="{{ route('central.plans.index') }}">Plans</a></li>
@endsection

@section('actions')
    <x-ui.button :href="route('central.plans.index')" variant="secondary" icon="arrow-left">Back</x-ui.button>
@endsection

@section('content')
    <div class="max-w-3xl space-y-6">
        @include('central.plans._form')

        <x-ui.card title="Fork this template"
                   subtitle="A deep copy: the same declared limits, features and parent, under a new name and slug.">
            <p class="mb-4 text-sm text-slate-500 dark:text-slate-400">
                The copy is a sibling of this template, not a child of it — so
                editing this one afterwards will not quietly reprice the fork.
            </p>

            <form method="POST" action="{{ route('central.plans.fork', $plan) }}" class="grid gap-4 sm:grid-cols-2">
                @csrf

                {{-- Prefixed so a failed fork never refills the edit form above. --}}
                <x-ui.input name="fork_name" label="New plan name"
                            :value="old('fork_name', $plan->name.' (copy)')" required />

                <x-ui.input name="fork_slug" label="New slug"
                            :value="old('fork_slug', $plan->slug.'-copy')" required />

                <x-ui.button type="submit" variant="secondary" icon="files">Fork template</x-ui.button>
            </form>
        </x-ui.card>
    </div>
@endsection