@extends('layouts.tenant')
@section('heading', __('Customers app'))
@section('subtitle', $managedUser->name)
@section('content')
    <x-ui.card :title="__('Link a customer account')" class="mx-auto max-w-2xl">
        <form method="GET" class="mb-4 flex items-end gap-2">
            <x-ui.input name="search" :label="__('Find a customer')" :value="request('search')" maxlength="100" />
            <x-ui.button type="submit" variant="secondary">{{ __('Search') }}</x-ui.button>
        </form>
        <form method="POST" action="{{ route('tenant.users.customer-app.update', $managedUser->id) }}" class="space-y-4">
            @csrf @method('PUT')
            <x-ui.select name="partner_id" :label="__('Customer')" :options="$partners" :value="$selected" :placeholder="__('No linked customer')" />
            <x-ui.button type="submit">{{ __('Save') }}</x-ui.button>
        </form>
    </x-ui.card>
@endsection
