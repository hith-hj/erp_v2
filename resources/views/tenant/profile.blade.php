@extends('layouts.tenant')

@section('heading', 'Profile')

@section('subtitle', 'Your account in this workspace.')

@section('content')
    <div class="max-w-lg rounded-lg bg-white dark:bg-slate-900 p-6 shadow">
        <dl class="space-y-2 text-sm">
            <div class="flex justify-between border-b border-slate-100 dark:border-slate-800 pb-2">
                <dt class="text-slate-500 dark:text-slate-400">Name</dt>
                <dd class="font-medium">{{ $user?->name }}</dd>
            </div>
            <div class="flex justify-between border-b border-slate-100 dark:border-slate-800 pb-2">
                <dt class="text-slate-500 dark:text-slate-400">Email</dt>
                <dd class="font-medium">{{ $user?->email }}</dd>
            </div>
            <div class="flex justify-between border-b border-slate-100 dark:border-slate-800 pb-2">
                <dt class="text-slate-500 dark:text-slate-400">Tenant</dt>
                <dd class="font-medium">{{ $tenant?->name }}</dd>
            </div>
            <div class="flex justify-between">
                <dt class="text-slate-500 dark:text-slate-400">Roles</dt>
                <dd class="font-medium">
                    {{ $user?->roles()->pluck('name')->implode(', ') ?: 'none' }}
                </dd>
            </div>
        </dl>
    </div>
@endsection
