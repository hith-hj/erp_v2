@extends('layouts.tenant')

@section('title', 'Sign in')

@section('content')
    <div class="mx-auto max-w-sm rounded-lg bg-white p-6 shadow">
        <h1 class="mb-1 text-lg font-semibold">Sign in</h1>
        <p class="mb-4 text-sm text-slate-500">{{ tenant()?->name }}</p>

        <form method="POST" action="{{ route('tenant.login.attempt') }}" class="space-y-4">
            @csrf

            <div>
                <label for="email" class="mb-1 block text-sm font-medium">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                       class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
            </div>

            <div>
                <label for="password" class="mb-1 block text-sm font-medium">Password</label>
                <input id="password" name="password" type="password" required
                       class="w-full rounded border border-slate-300 px-3 py-2 text-sm">
            </div>

            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="remember" value="1" class="rounded border-slate-300">
                Remember me
            </label>

            <button type="submit"
                    class="w-full rounded bg-indigo-700 px-4 py-2 text-sm font-medium text-white hover:bg-indigo-600">
                Sign in
            </button>
        </form>
    </div>
@endsection
