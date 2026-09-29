@extends('layouts.central')

@section('heading', 'Settings')

@section('subtitle', 'Platform-wide information for the central console.')

@section('content')
    <div class="grid max-w-3xl gap-6 sm:grid-cols-2">
        <div class="rounded-lg bg-white dark:bg-slate-900 p-6 shadow">
            <h2 class="mb-4 font-semibold">Application</h2>
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between">
                    <dt class="text-slate-500 dark:text-slate-400">Central host</dt>
                    <dd class="font-mono font-medium">{{ $centralHost }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-slate-500 dark:text-slate-400">Locale</dt>
                    <dd class="font-medium">{{ $locale }}</dd>
                </div>
            </dl>
        </div>

        <div class="rounded-lg bg-white dark:bg-slate-900 p-6 shadow">
            <h2 class="mb-4 font-semibold">Appearance</h2>
            <p class="text-sm text-slate-500 dark:text-slate-400">
                Theme (light / dark), text direction (LTR / RTL) and the side-nav style
                (labels or icons) are remembered per device in this browser.
            </p>
        </div>
    </div>
@endsection