<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\View\View;

final class LandingController
{
    public function platform(): View
    {
        return view('platform', [
            'kind' => 'platform',
            'name' => config('app.name'),
            'loginUrl' => route('central.login'),
            'headline' => 'Your operations. One organized workspace.',
            'description' => 'Bring your teams, materials, and operational databases together in a workspace built for your organization.',
            'callToAction' => 'Platform administration',
            'features' => [
                ['Separate workspaces', 'Each organization works in its own tenant workspace.'],
                ['Controlled access', 'Administrators choose which databases each team member can use.'],
                ['Clear records', 'Keep materials organized with a traceable record of changes.'],
            ],
        ]);
    }

    public function central(): View
    {
        return view('landing', [
            'kind' => 'central', 'name' => __('Central Admin'), 'loginUrl' => route('central.login'),
            'headline' => 'A clear view across your organizations.',
            'description' => 'Manage tenant workspaces, subscriptions, and database provisioning from the central console.',
            'callToAction' => 'Central sign in',
            'features' => [
                ['Tenant management', 'Provision workspaces and manage their lifecycle.'],
                ['Subscriptions', 'Review plans, usage, and workspace entitlements.'],
                ['Administrator support', 'Help tenant administrators recover access when needed.'],
            ],
        ]);
    }

    public function tenant(): View
    {
        return view('landing', [
            'kind' => 'tenant', 'name' => tenant()->name, 'loginUrl' => route('tenant.login'),
            'headline' => 'Welcome to your team’s workspace.',
            'description' => 'Sign in to access your organization’s materials and the operational databases assigned to you.',
            'callToAction' => 'Sign in to your workspace',
            'features' => [
                ['Your workspace', 'Work with your organization’s own operational records.'],
                ['Assigned databases', 'Choose from the active databases your administrator has made available.'],
                ['Everyday operations', 'Find, create, and maintain materials according to your role.'],
            ],
        ]);
    }
}
