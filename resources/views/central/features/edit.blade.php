@extends('layouts.central')

@section('title', $feature->key)
@section('heading', $feature->key)

@section('subtitle', __('Renaming a key does not rename the plans that already grant it — grants reference it as free text and keep working.'))

@section('crumbs')
    <li><a href="{{ route('central.features.index') }}">{{ __('Features') }}</a></li>
@endsection

@section('actions')
    <x-ui.button :href="route('central.features.index')" variant="secondary" icon="arrow-left">{{ __('Back') }}</x-ui.button>
@endsection

@section('content')
    @include('central.features._form')
@endsection