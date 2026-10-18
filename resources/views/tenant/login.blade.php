@extends('layouts.tenant')

@section('heading', __('Sign in'))

@section('content')
    <x-ui.card class="mx-auto max-w-sm">
        <p class="mb-4 text-center text-sm text-slate-500 dark:text-slate-400">{{ tenant()?->name }}</p>

        <form method="POST" action="{{ route('tenant.login.attempt') }}" class="space-y-4">
            @csrf

            <x-ui.input name="email" type="email" :label="__('Email')" icon="person" :value="old('email')" required autofocus />

            <x-ui.input name="password" type="password" :label="__('Password')" icon="lock" required />

            <x-ui.checkbox name="remember" value="1" :label="__('Remember me')" />

            <x-ui.button type="submit" class="w-full">{{ __('Sign in') }}</x-ui.button>
        </form>
    </x-ui.card>
@endsection
