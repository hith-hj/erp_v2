@extends('layouts.tenant')
@section('heading', __('manual.title'))
@section('content')
    <div class="mx-auto max-w-5xl space-y-5">
        <p class="text-sm text-slate-600 dark:text-slate-400">{{ __('manual.description') }}</p>
        <form method="GET" class="flex items-end gap-3">
            <div class="min-w-0 flex-1"><x-ui.input name="q" :label="__('manual.search')" :value="$search" maxlength="100" icon="search" /></div>
            <x-ui.button type="submit">{{ __('Search') }}</x-ui.button>
            @if ($search !== '')<x-ui.button :href="route('tenant.user-manual')" variant="secondary">{{ __('manual.clear') }}</x-ui.button>@endif
        </form>
        @if ($sections->isNotEmpty())
            <nav aria-label="{{ __('manual.contents') }}" class="rounded-xl bg-white p-4 ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800">
                <h2 class="mb-3 text-sm font-semibold">{{ __('manual.contents') }}</h2>
                <ul class="grid gap-2 text-sm sm:grid-cols-2">
                    @foreach ($sections as $key => $section)<li><a href="#{{ $key }}" class="text-accent underline underline-offset-4">{{ $section['title'] }}</a></li>@endforeach
                </ul>
            </nav>
        @endif
        @forelse ($sections as $key => $section)
            <section id="{{ $key }}" class="scroll-mt-5 rounded-xl bg-white p-5 ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800">
                <h2 class="text-base font-semibold">{{ $section['title'] }}</h2>
                <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">{{ $section['intro'] }}</p>
                <ol class="mt-4 list-decimal space-y-3 ps-5 text-sm leading-relaxed">
                    @foreach ($section['steps'] as $step)<li class="ps-1">{{ $step }}</li>@endforeach
                </ol>
            </section>
        @empty
            <x-ui.empty-state icon="search" :title="__('manual.empty')" />
        @endforelse
    </div>
@endsection
