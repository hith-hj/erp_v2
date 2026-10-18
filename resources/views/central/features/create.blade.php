@extends('layouts.central')

@section('heading', __('New feature'))

@section('subtitle', __('Define what a plan may grant. Templates then choose whether to grant it, deny it, or inherit the decision.'))

@section('crumbs')
    <li><a href="{{ route('central.features.index') }}">{{ __('Features') }}</a></li>
@endsection

@section('content')
    @include('central.features._form')
@endsection