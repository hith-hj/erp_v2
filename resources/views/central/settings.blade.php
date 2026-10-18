@extends('layouts.central')

@section('heading', __('Settings'))

@section('subtitle', __('Platform-wide information for the central console.'))

@section('content')
    <div class="grid max-w-3xl gap-6 sm:grid-cols-2">
        <x-ui.card :title="__('Application')">
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between">
                    <dt class="text-slate-500 dark:text-slate-400">{{ __('Central host') }}</dt>
                    <dd class="font-mono font-medium">{{ $centralHost }}</dd>
                </div>

                <div class="flex justify-between">
                    <dt class="text-slate-500 dark:text-slate-400">{{ __('Locale') }}</dt>
                    <dd class="font-medium">{{ $locale }}</dd>
                </div>
            </dl>
        </x-ui.card>

        <x-ui.card :title="__('Appearance')">
            <p class="text-sm text-slate-500 dark:text-slate-400">
                Theme (light / dark), text direction (LTR / RTL) and the side-nav style
                (labels or icons) are remembered per device in this browser.
            </p>
        </x-ui.card>
    </div>
@endsection