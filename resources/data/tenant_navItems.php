<?php

declare(strict_types=1);

return [
    [
        'label' => 'Management',
        'items' => [
            [
                'label' => 'Dashboard',
                'url' => route('tenant.dashboard'),
                'icon' => 'bi-speedometer2',
                'routes' => ['tenant.dashboard'],
            ],
            [
                'label' => 'Databases',
                'url' => route('tenant.operational-databases.index'),
                'icon' => 'bi-database',
                'routes' => ['tenant.operational-databases.*'],
                // Same ability the Gate uses (TenancyServiceProvider), so the
                // entry disappears for roles without `databases.*`.
                'ability' => 'databases.*',
            ],
        ],
    ],
    [
        'label' => 'Operations',
        'items' => [
            [
                'label' => 'Materials',
                'url' => route('tenant.materials.index'),
                'icon' => 'bi-box-seam',
                'routes' => ['tenant.materials.*'],
                'ability' => 'databases.*',
            ],
        ],
    ],
];
