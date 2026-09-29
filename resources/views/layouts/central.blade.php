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

    $navGroups = [
        [
            'label' => null,
            'items' => [
                [
                    'label' => 'Dashboard',
                    'url' => route('central.dashboard'),
                    'icon' => 'bi-speedometer2',
                    'routes' => ['central.dashboard'],
                ],
            ],
        ],
        [
            'label' => 'Administration',
            'items' => [
                [
                    'label' => 'Tenants',
                    'url' => route('central.tenants.index'),
                    'icon' => 'bi-buildings',
                    'routes' => ['central.tenants.index', 'central.tenants.show', 'central.tenants.databases.index'],
                ],
            ],
        ],
    ];
@endphp