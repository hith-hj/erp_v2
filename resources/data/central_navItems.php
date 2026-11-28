<?php

declare(strict_types=1);

return [
    [
        'label' => 'Administration',
        'items' => [
            [
                'label' => __('feedback.inbox'),
                'url' => route('central.feedback.index'),
                'icon' => 'bi-chat-left-text',
                'routes' => ['central.feedback.*'],
            ],
            [
                'label' => 'Dashboard',
                'url' => route('central.dashboard'),
                'icon' => 'bi-speedometer2',
                'routes' => ['central.dashboard'],
            ],
            [
                'label' => __('monitoring.title'),
                'url' => route('central.monitoring.index'),
                'icon' => 'bi-activity',
                'routes' => ['central.monitoring.index'],
            ],
            [
                'label' => 'Tenants',
                'url' => route('central.tenants.index'),
                'icon' => 'bi-buildings',
                'routes' => [
                    'central.tenants.index',
                    'central.tenants.show',
                    'central.tenants.databases.index',
                    'central.tenants.admins.*',
                    'central.subscriptions.show',
                ],
            ],
            [
                'label' => 'Plans',
                'url' => route('central.plans.index'),
                'icon' => 'bi-card-checklist',
                'routes' => ['central.plans.index', 'central.plans.create', 'central.plans.edit'],
            ],
            [
                'label' => 'Features',
                'url' => route('central.features.index'),
                'icon' => 'bi-puzzle',
                'routes' => ['central.features.index'],
            ],
        ],
    ],
];
