@extends('layouts.app')

{{--
    Central console shell. Supplies the layout config and hands the actual
    markup to the shared `layouts.app` shell.
--}}
@php
    $context = 'central';

    $brand = [
        'name' => 'Central Admin',
        'icon' => 'bi-shield-lock',
        'url' => route('central.dashboard'),
    ];

    // One fixed primary colour for the central console (indigo-700).
    $primary = '67 56 202';

    // Central users have no roles or permissions yet, so nothing is hidden today.
    // The filter is applied anyway so that adding `'roles' => [...]` to an entry
    // below is all that is needed once the console grows its own RBAC.
    $navGroups = \App\Support\Navigation::forType('central', auth('central')->user());
@endphp