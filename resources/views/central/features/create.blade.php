@extends('layouts.central')

@section('title', __('New feature'))
@section('heading', __('New feature'))

@section('subtitle', __('Define what a plan may grant. Templates then choose whether to grant it, deny it, or inherit the decision.'))

@section('crumbs')
    <li><a href="{{ route('central.features.index') }}">{{ __('Features') }}</a></li>
@endsection

@section('actions')
    <x-ui.button :href="route('central.features.index')" variant="secondary" icon="arrow-left">{{ __('Back') }}</x-ui.button>
@endsection

@section('content')
    @include('central.features._form')
@endsection