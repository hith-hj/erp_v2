@extends('layouts.tenant')

@section('heading', 'Sign in')

@section('content')
    <div class="mx-auto max-w-sm rounded-lg bg-white dark:bg-slate-900 p-6 shadow">
        <p class="mb-4 text-center text-sm text-slate-500 dark:text-slate-400">{{ tenant()?->name }}</p>

        <form method="POST" action="{{ route('tenant.login.attempt') }}" class="space-y-4">
            @csrf

            <div>
                <label for="email" class="mb-1 block text-sm font-medium">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                       class="w-full rounded border border-slate-300 dark:border-slate-600 px-3 py-2 text-sm">
            </div>

            <div>
                <label for="password" class="mb-1 block text-sm font-medium">Password</label>
                <input id="password" name="password" type="password" required
                       class="w-full rounded border border-slate-300 dark:border-slate-600 px-3 py-2 text-sm">
            </div>

            <label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                <input type="checkbox" name="remember" value="1" class="rounded border-slate-300 dark:border-slate-600">
                Remember me
            </label>

            <button type="submit"
                    class="w-full rounded bg-primary px-4 py-2 text-sm font-medium text-white hover:bg-primary/80">
                Sign in
            </button>
        </form>
    </div>
@endsection
