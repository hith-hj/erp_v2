@extends('layouts.app')

{{--
    Tenant shell. Supplies the layout config (including the variable primary
    colour derived from the tenant's `primary_color` setting) and hands the
    actual markup to the shared `layouts.app` shell.
--}}
@php
    $context = 'tenant';

    $brand = [
        'name' => tenant()?->name ?? 'Tenant',
        'icon' => 'bi-buildings',
        'url' => route('tenant.dashboard'),
    ];

    // `tenant_primary_color()` returns a validated `#rrggbb` value; the shell
    // consumes an "R G B" triplet for `rgb(var(--color-primary) / <alpha>)`.
    $hex = tenant_primary_color();
    $primary = implode(' ', [
        (string) hexdec(substr($hex, 1, 2)),
        (string) hexdec(substr($hex, 3, 2)),
        (string) hexdec(substr($hex, 5, 2)),
    ]);

    $navGroups = [
        [
            'label' => null,
            'items' => [
                [
                    'label' => 'Dashboard',
                    'url' => route('tenant.dashboard'),
                    'icon' => 'bi-speedometer2',
                    'routes' => ['tenant.dashboard'],
                ],
            ],
        ],
        [
            'label' => 'Operations',
            'items' => [
                [
                    'label' => 'Data sources',
                    'url' => route('tenant.operational-databases.index'),
                    'icon' => 'bi-database',
                    'routes' => ['tenant.operational-databases.*'],
                ],
                [
                    'label' => 'Materials',
                    'url' => route('tenant.materials.index'),
                    'icon' => 'bi-box-seam',
                    'routes' => ['tenant.materials.*'],
                ],
            ],
        ],
        [
            'label' => 'Account',
            'items' => [
                [
                    'label' => 'Profile',
                    'url' => route('tenant.profile'),
                    'icon' => 'bi-person',
                    'routes' => ['tenant.profile'],
                ],
                [
                    'label' => 'Settings',
                    'url' => route('tenant.settings'),
                    'icon' => 'bi-gear',
                    'routes' => ['tenant.settings', 'tenant.settings.update'],
                ],
            ],
        ],
    ];
@endphp