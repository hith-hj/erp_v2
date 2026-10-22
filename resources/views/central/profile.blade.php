@extends('layouts.central')

@section('title', __('Profile'))
@section('heading', __('Profile'))

@section('subtitle', __('Your central administrator account.'))

@section('content')
    <x-ui.card class="max-w-3xl" :title="__('Account')" :subtitle="__('Your identity in the central console.')">
        <dl class="space-y-3 text-sm">
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-2 dark:border-slate-800">
                <dt class="text-slate-500 dark:text-slate-400">{{ __('Name') }}</dt>
                <dd class="min-w-0 break-all font-medium">{{ $user?->name }}</dd>
            </div>

            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-2 dark:border-slate-800">
                <dt class="text-slate-500 dark:text-slate-400">{{ __('Email') }}</dt>
                <dd class="min-w-0 break-all font-medium">{{ $user?->email }}</dd>
            </div>

            <div class="flex flex-wrap items-start justify-between gap-3">
                <dt class="text-slate-500 dark:text-slate-400">{{ __('Access level') }}</dt>
                <dd><x-ui.badge tone="primary">{{ __('Central administrator') }}</x-ui.badge></dd>
            </div>
        </dl>
    </x-ui.card>
@endsection