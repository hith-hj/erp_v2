@extends('layouts.central')

@section('heading', __('New plan'))

@section('subtitle', __('A template is what a tenant is subscribed to. It declares limits and features — whatever it leaves out is inherited from its parent, not set to zero.'))

@section('crumbs')
    <li><a href="{{ route('central.plans.index') }}">{{ __('Plans') }}</a></li>
@endsection

@section('content')
    <div class="max-w-3xl">
        @include('central.plans._form')
    </div>
@endsection