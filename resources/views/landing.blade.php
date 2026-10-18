@extends('layouts.public')

@section('content')
    <div class="max-w-3xl">
        <p class="mb-4 text-sm font-semibold uppercase tracking-widest text-slate-600 dark:text-slate-300">{{ $name }}</p>
        <h1 class="text-4xl font-semibold leading-tight tracking-tight sm:text-6xl">{{ __($headline) }}</h1>
        <p class="mt-6 max-w-2xl text-lg leading-relaxed text-slate-600 dark:text-slate-300">{{ __($description) }}</p>
        <div class="mt-8 flex flex-wrap gap-3">
            <x-ui.button :href="$loginUrl" size="lg">{{ __($callToAction) }}</x-ui.button>
            @if ($kind === 'platform')
                <a href="#workspaces" class="inline-flex items-center rounded-lg border border-slate-300 px-4 py-3 font-medium dark:border-slate-600">{{ __('Find your workspace') }}</a>
            @endif
        </div>
    </div>
    <div class="mt-16 grid gap-5 md:grid-cols-3">
        @foreach ($features as [$title, $body])
            <x-ui.card :title="__($title)"><p class="text-sm leading-relaxed text-slate-600 dark:text-slate-300">{{ __($body) }}</p></x-ui.card>
        @endforeach
    </div>
    @if ($kind === 'platform')
        <x-ui.card id="workspaces" class="mt-10" :title="__('Find your workspace')">
            <p class="text-slate-600 dark:text-slate-300">{{ __('Use the workspace address provided by your administrator to sign in. Each organization has its own workspace.') }}</p>
        </x-ui.card>
    @endif
@endsection
