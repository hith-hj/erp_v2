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
            ['label' => 'Notifications', 'url' => route('tenant.notifications.index'), 'icon' => 'bi-bell', 'route' => 'tenant.notifications.index', 'routes' => ['tenant.notifications.*']],
            [
                'label' => 'Databases',
                'icon' => 'bi-database',
                'routes' => ['tenant.operational-databases.*', 'tenant.database-management.*'],
                'items' => [
                    [
                        'label' => 'Operational databases',
                        'url' => route('tenant.operational-databases.index'),
                        'icon' => 'bi-database',
                        'route' => 'tenant.operational-databases.index',
                        'routes' => ['tenant.operational-databases.*'],
                    ],
                    [
                        'label' => 'Provision database',
                        'url' => route('tenant.database-management.create'),
                        'icon' => 'bi-database-add',
                        'route' => 'tenant.database-management.create',
                        'routes' => ['tenant.database-management.create', 'tenant.database-management.store'],
                    ],
                    [
                        'label' => 'Database access control',
                        'url' => route('tenant.database-management.index'),
                        'icon' => 'bi-shield-lock',
                        'route' => 'tenant.database-management.index',
                        'routes' => ['tenant.database-management.index', 'tenant.database-management.access'],
                    ],
                ],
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
            [
                'label' => __('recycle.title'),
                'url' => route('tenant.recycle-bin.index'),
                'icon' => 'bi-trash',
                'route' => 'tenant.recycle-bin.index',
                'routes' => ['tenant.recycle-bin.*'],
            ],
        ],
    ],
    [
        'label' => 'Operations',
        'items' => [
            [
                'label' => 'Accounting',
                'icon' => 'bi-journal-text',
                'routes' => ['tenant.accounting.*', 'tenant.ledgers.*', 'tenant.budgets.*', 'tenant.cashiers.*', 'tenant.cash-postings.*', 'tenant.balance-reports.*'],
                'items' => [
                    ['label' => 'Accounting', 'url' => route('tenant.accounting.index'), 'icon' => 'bi-journal-text', 'route' => 'tenant.accounting.index', 'routes' => ['tenant.accounting.*']],
                    ['label' => 'Balance reports', 'url' => route('tenant.balance-reports.index'), 'icon' => 'bi-bar-chart-line', 'route' => 'tenant.balance-reports.index', 'routes' => ['tenant.balance-reports.*']],
                    ['label' => 'Cash ledger', 'url' => route('tenant.ledgers.index'), 'icon' => 'bi-journal', 'route' => 'tenant.ledgers.index', 'routes' => ['tenant.ledgers.*']],
                    ['label' => 'Financial position', 'url' => route('tenant.budgets.index'), 'icon' => 'bi-bar-chart', 'route' => 'tenant.budgets.index', 'routes' => ['tenant.budgets.*']],
                    [
                        'label' => 'Cashiers',
                        'url' => route('tenant.cashiers.index'),
                        'icon' => 'bi-safe',
                        'route' => 'tenant.cashiers.index',
                        'routes' => ['tenant.cashiers.*', 'tenant.cash-postings.*'],
                    ],
                ],
            ],
            [
                'label' => 'Inventories',
                'url' => route('tenant.inventories.index'),
                'icon' => 'bi-buildings',
                'route' => 'tenant.inventories.index',
                'routes' => ['tenant.inventories.*', 'tenant.stock.*'],
            ],
            [
                'label' => 'Purchases and sales',
                'url' => route('tenant.documents.index'),
                'icon' => 'bi-receipt',
                'route' => 'tenant.documents.index',
                'routes' => ['tenant.documents.*'],
            ],
            [
                'label' => 'Customer requests',
                'url' => route('tenant.customer-orders.index'),
                'icon' => 'bi-clipboard-check',
                'route' => 'tenant.customer-orders.index',
                'routes' => ['tenant.customer-orders.*'],
            ],
            [
                'label' => 'Materials',
                'icon' => 'bi-box-seam',
                'routes' => ['tenant.materials.*', 'tenant.material-statistics.*', 'tenant.manufacturing.*'],
                'items' => [
                    [
                        'label' => 'Materials',
                        'url' => route('tenant.materials.index'),
                        'icon' => 'bi-box-seam',
                        'route' => 'tenant.materials.index',
                        'routes' => ['tenant.materials.*'],
                    ],
                    ['label' => 'Material statistics', 'url' => route('tenant.material-statistics.index'), 'icon' => 'bi-graph-up', 'route' => 'tenant.material-statistics.index', 'routes' => ['tenant.material-statistics.*']],
                    [
                        'label' => 'Manufacturing',
                        'url' => route('tenant.manufacturing.index'),
                        'icon' => 'bi-gear',
                        'route' => 'tenant.manufacturing.index',
                        'routes' => ['tenant.manufacturing.*'],
                    ],
                ],
            ],

            [
                'label' => 'Cards',
                'icon' => 'bi-collection',
                'items' => array_map(fn (App\Enums\ReferenceResource $resource): array => [
                    'label' => $resource->label(),
                    'url' => route('tenant.'.$resource->value.'.index'),
                    'icon' => 'bi-'.$resource->icon(),
                    'route' => 'tenant.'.$resource->value.'.index',
                    'routes' => ['tenant.'.$resource->value.'.*'],
                ], App\Enums\ReferenceResource::cases()),
            ],
        ],
    ],
];
