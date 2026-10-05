@extends('layouts.central')

@section('heading', 'New feature')

@section('subtitle', 'Define what a plan may grant. Templates then choose whether to grant it, deny it, or inherit the decision.')

@section('crumbs')
    <li><a href="{{ route('central.features.index') }}">Features</a></li>
@endsection

@section('content')
    @include('central.features._form')
@endsection