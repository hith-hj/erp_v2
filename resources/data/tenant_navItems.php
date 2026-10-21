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
                'route' => 'tenant.dashboard',
                'routes' => ['tenant.dashboard'],
            ],
            [
                'label' => 'Databases',
                'url' => route('tenant.operational-databases.index'),
                'icon' => 'bi-database',
                'route' => 'tenant.operational-databases.index',
                'routes' => ['tenant.operational-databases.*', 'tenant.database-management.*'],
                // Unguarded route ⇒ visible to every signed-in user, matching
                // the selector itself (Spec §16). Visibility is derived from
                // the route's `can:` middleware, never declared here.
            ],
            [
                'label' => 'Users',
                'url' => route('tenant.users.index'),
                'icon' => 'bi-people',
                'route' => 'tenant.users.index',
                'routes' => ['tenant.users.*'],
            ],
            [
                'label' => 'Roles and permissions',
                'url' => route('tenant.roles.index'),
                'icon' => 'bi-shield-lock',
                'route' => 'tenant.roles.index',
                'routes' => ['tenant.roles.*'],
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
                // Landing route — the screen this link opens. Its `can:materials.view`
                // is what shows or hides the entry, so no ability is written here.
                'route' => 'tenant.materials.index',
                'routes' => ['tenant.materials.*'],
            ],
        ],
    ],
];
