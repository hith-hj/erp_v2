@extends('layouts.central')

@section('title', __('Settings'))
@section('heading', __('Settings'))

@section('subtitle', __('Platform-wide information for the central console.'))

@section('content')
    <div class="grid max-w-5xl gap-6 sm:grid-cols-2">
        <x-ui.card body-class="space-y-4" :title="__('Application')">
            <dl class="space-y-2 text-sm">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <dt class="text-slate-500 dark:text-slate-400">{{ __('Central host') }}</dt>
                    <dd class="min-w-0 break-all font-mono font-medium">{{ $centralHost }}</dd>
                </div>

                <div class="flex flex-wrap items-start justify-between gap-3">
                    <dt class="text-slate-500 dark:text-slate-400">{{ __('Locale') }}</dt>
                    <dd class="min-w-0 break-all font-medium">{{ $locale }}</dd>
                </div>
            </dl>
        </x-ui.card>

        <x-ui.card body-class="space-y-4" :title="__('Appearance')">
            <p class="text-sm text-slate-500 dark:text-slate-400">
                {{ __('Appearance preferences are saved in this browser. Use the header controls to change the theme and language, or the sidebar control to change its layout.') }}
            </p>
        </x-ui.card>
    </div>
@endsection