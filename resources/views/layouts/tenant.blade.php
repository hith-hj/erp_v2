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

    $navGroups = \App\Support\Navigation::forType('tenant', auth('tenant')->user());
@endphp