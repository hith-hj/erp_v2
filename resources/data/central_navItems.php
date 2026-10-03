<?php

declare(strict_types=1);

return [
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
