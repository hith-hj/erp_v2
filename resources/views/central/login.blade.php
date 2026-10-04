@extends('layouts.central')

@section('heading', 'Central sign in')

@section('content')
    <x-ui.card class="mx-auto max-w-sm">
        <form method="POST" action="{{ route('central.login.attempt') }}" class="space-y-4">
            @csrf

            <x-ui.input name="email" type="email" label="Email" icon="person" :value="old('email')" required autofocus />

            <x-ui.input name="password" type="password" label="Password" icon="lock" required />

            <x-ui.checkbox name="remember" value="1" label="Remember me" />

            <x-ui.button type="submit" class="w-full">Sign in</x-ui.button>
        </form>
    </x-ui.card>
@endsection
