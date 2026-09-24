@extends('layouts.tenant')

@section('title', 'Profile')

@section('content')
    <h1 class="mb-6 text-xl font-semibold">Profile</h1>

    <div class="rounded-lg bg-white p-6 shadow">
        <dl class="space-y-2 text-sm">
            <div class="flex justify-between border-b border-slate-100 pb-2">
                <dt class="text-slate-500">Name</dt>
                <dd class="font-medium">{{ $user?->name }}</dd>
            </div>
            <div class="flex justify-between border-b border-slate-100 pb-2">
                <dt class="text-slate-500">Email</dt>
                <dd class="font-medium">{{ $user?->email }}</dd>
            </div>
            <div class="flex justify-between border-b border-slate-100 pb-2">
                <dt class="text-slate-500">Tenant</dt>
                <dd class="font-medium">{{ $tenant?->name }}</dd>
            </div>
            <div class="flex justify-between">
                <dt class="text-slate-500">Roles</dt>
                <dd class="font-medium">
                    {{ $user?->roles()->pluck('name')->implode(', ') ?: 'none' }}
                </dd>
            </div>
        </dl>
    </div>
@endsection
