@extends('layouts.central')

@section('title', __('New plan'))
@section('heading', __('New plan'))

@section('subtitle', __('Choose a name, limits, and features for the new plan.'))

@section('crumbs')
    <li><a href="{{ route('central.plans.index') }}">{{ __('Plans') }}</a></li>
@endsection

@section('actions')
    <x-ui.button :href="route('central.plans.index')" variant="secondary" icon="arrow-left">{{ __('Back') }}</x-ui.button>
@endsection

@section('content')
    <div class="max-w-4xl">
        @include('central.plans._form')
    </div>
@endsection