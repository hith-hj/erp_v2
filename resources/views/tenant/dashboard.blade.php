@extends('layouts.tenant')

@section('title', __('Dashboard'))
@section('heading', $tenant?->name ?? __('Dashboard'))
@section('subtitle', __('Your workspace at a glance.'))
@section('actions')
    @can('manage-databases')
    <x-ui.button :href="route('tenant.operational-databases.index')" icon="database">{{ __('Choose operational database') }}</x-ui.button>
    @endcan
@endsection

@section('content')
    <div class="space-y-6">
        <section class="relative overflow-hidden rounded-2xl border border-primary/20 bg-primary/5 p-5 sm:p-7" aria-labelledby="workspace-welcome">
            <div class="pointer-events-none absolute -end-12 -top-16 h-56 w-56 rounded-full bg-primary/10" aria-hidden="true"></div>
            <div class="relative flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between">
                <div class="min-w-0">
                    <p class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">{{ __('Your workspace') }}</p>
                    <h2 id="workspace-welcome" class="break-words text-2xl font-semibold tracking-tight sm:text-3xl">{{ __('Welcome back, :name.', ['name' => $dashboardUser->name]) }}</h2>
                    <p class="mt-2 max-w-xl text-sm leading-6 text-slate-600 dark:text-slate-300">{{ __('Continue your daily tasks in your workspace’s active operational database.') }}</p>
                </div>
                <div class="min-w-0 rounded-xl border border-primary/15 bg-white/80 p-4 dark:bg-slate-900/80 lg:w-80 lg:shrink-0">
                    <p class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ __('Current operational database') }}</p>
                    <p class="mt-2 break-words text-base font-semibold">{{ $selectedOperationalDatabase?->name ?? __('No database selected') }}</p>
                    <p class="mt-1 text-xs leading-5 text-slate-500 dark:text-slate-400">{{ $selectedOperationalDatabase ? __('Your operational screens use this database.') : (tenant_can('manage-databases') ? __('Select a database below to start working with its records.') : __('Contact your administrator to enable access to the active workspace database.')) }}</p>
                </div>
            </div>
        </section>

        <div class="grid gap-4 sm:grid-cols-3">
            @php
                $metrics = [
                    ['label' => __('Accessible operational databases'), 'value' => number_format($accessibleOperationalDatabaseCount), 'hint' => __('Active databases granted to your account'), 'icon' => 'database'],
                    ['label' => __('Storage used'), 'value' => number_format($accessibleStorageBytes / 1048576, 1).' MB', 'hint' => __('Across your accessible databases'), 'icon' => 'hdd-stack'],
                    ['label' => $canManageUsers ? __('Active team members') : __('Assigned roles'), 'value' => number_format($canManageUsers ? $activeUserCount : $dashboardRoles->count()), 'hint' => $canManageUsers ? __('Current active accounts in this workspace') : __('Your roles define what you can do'), 'icon' => 'people'],
                ];
            @endphp
            @foreach ($metrics as $metric)
                <x-ui.card>
                    <div class="flex items-start justify-between gap-3">
                        <div><p class="text-xs font-medium text-slate-500 dark:text-slate-400">{{ $metric['label'] }}</p><p class="mt-2 text-3xl font-semibold tabular-nums">{{ $metric['value'] }}</p></div>
                        <span class="rounded-lg bg-primary/10 p-2.5 text-primary"><x-ui.icon :name="$metric['icon']" /></span>
                    </div>
                    <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">{{ $metric['hint'] }}</p>
                </x-ui.card>
            @endforeach
        </div>

        <div class="grid items-start gap-6 xl:grid-cols-3">
            <div class="space-y-6 xl:col-span-2">
                @can('manage-databases')
                <x-ui.card :title="__('Your operational databases')" :subtitle="__('Only active databases you have been granted are shown.')" :padded="false">
                    <x-slot:header><x-ui.button :href="route('tenant.operational-databases.index')" variant="ghost" size="sm">{{ __('View all databases') }}</x-ui.button></x-slot:header>
                    <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($dashboardDatabases as $database)
                            <li class="flex flex-wrap items-center justify-between gap-3 p-4 sm:px-5">
                                <div class="flex min-w-0 flex-1 items-center gap-3">
                                    <span class="shrink-0 rounded-lg bg-slate-100 p-3 dark:bg-slate-800"><x-ui.icon name="database" /></span>
                                    <div class="min-w-0"><p class="break-words text-sm font-semibold">{{ $database->name }}</p><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ strtoupper($database->driver->value) }} · {{ number_format($database->size_bytes / 1048576, 1) }} MB @if ($database->is_default) · {{ __('Default') }} @endif</p></div>
                                </div>
                                @if ($selectedOperationalDatabase?->id === $database->id)
                                    <x-ui.badge tone="success">{{ __('Selected') }}</x-ui.badge>
                                @else
                                    <form method="POST" action="{{ route('tenant.operational-databases.select') }}" data-confirm="{{ __('Activate this database for the entire workspace? All users with access will use it on their next request.') }}">
                                        @csrf
                                        <input type="hidden" name="database" value="{{ $database->id }}">
                                        <x-ui.button type="submit" variant="secondary" size="sm">{{ __('Activate database') }}</x-ui.button>
                                    </form>
                                @endif
                            </li>
                        @empty
                            <li class="px-5 py-10 text-center">
                                <x-ui.icon name="database-exclamation" class="text-3xl text-slate-400" />
                                <p class="mt-3 text-sm font-semibold">{{ __('No databases available yet') }}</p>
                                <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-500 dark:text-slate-400">{{ __('Ask your administrator to grant access to an active operational database.') }}</p>
                                @can('manage-databases')
                                    <div class="mt-4"><x-ui.button :href="route('tenant.database-management.index')" variant="secondary">{{ __('Manage databases') }}</x-ui.button></div>
                                @endcan
                            </li>
                        @endforelse
                    </ul>
                    @if ($accessibleOperationalDatabaseCount > $dashboardDatabases->count())
                        <x-slot:footer><p class="text-xs text-slate-500 dark:text-slate-400">{{ __('Showing :shown of :total databases.', ['shown' => $dashboardDatabases->count(), 'total' => $accessibleOperationalDatabaseCount]) }}</p></x-slot:footer>
                    @endif
                </x-ui.card>
                @endcan

                <x-ui.card :title="__('Quick actions')">
                    @php
                        $quickActions = [];
                        if ($selectedOperationalDatabase && tenant_can('materials.view')) {
                            $quickActions[] = ['route' => 'tenant.materials.index', 'label' => __('Materials'), 'hint' => __('Browse and maintain records in your selected database.'), 'icon' => 'box-seam'];
                        }
                        if ($selectedOperationalDatabase && tenant_can('materials.create')) {
                            $quickActions[] = ['route' => 'tenant.materials.create', 'label' => __('New material'), 'hint' => __('Add a material to your selected database.'), 'icon' => 'plus-circle'];
                        }
                        if ($canManageUsers) {
                            $quickActions[] = ['route' => 'tenant.users.index', 'label' => __('Users'), 'hint' => __('Manage your team and their database access.'), 'icon' => 'people'];
                            $quickActions[] = ['route' => 'tenant.roles.index', 'label' => __('Roles and permissions'), 'hint' => __('Define what each role can access.'), 'icon' => 'shield-check'];
                        }
                        $quickActions[] = ['route' => 'tenant.profile', 'label' => __('Profile'), 'hint' => __('Review your account and assigned roles.'), 'icon' => 'person-circle'];
                    @endphp
                    <div class="grid gap-3 sm:grid-cols-2">
                        @foreach ($quickActions as $action)
                            <a href="{{ route($action['route']) }}" class="rounded-xl border border-slate-200 p-4 transition hover:border-primary/50 hover:bg-primary/5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary dark:border-slate-700">
                                <x-ui.icon :name="$action['icon']" class="text-lg text-primary" /><p class="mt-2 text-sm font-semibold">{{ $action['label'] }}</p><p class="mt-1 text-xs leading-5 text-slate-500 dark:text-slate-400">{{ $action['hint'] }}</p>
                            </a>
                        @endforeach
                    </div>
                </x-ui.card>
            </div>

            <div class="space-y-6">
                @if ($canManageUsers)
                    <x-ui.card :title="__('Team overview')">
                        <dl class="space-y-4 text-sm">
                            <div class="flex items-center justify-between gap-3"><dt class="text-slate-500 dark:text-slate-400">{{ __('Active') }}</dt><dd class="font-semibold tabular-nums">{{ number_format($activeUserCount) }}</dd></div>
                            <div class="flex items-center justify-between gap-3"><dt class="text-slate-500 dark:text-slate-400">{{ __('Suspended') }}</dt><dd class="font-semibold tabular-nums">{{ number_format($suspendedUserCount) }}</dd></div>
                        </dl>
                        <div class="mt-5"><x-ui.button :href="route('tenant.users.create')" variant="secondary" size="sm" icon="person-plus">{{ __('New user') }}</x-ui.button></div>
                    </x-ui.card>
                @endif
                <x-ui.card :title="__('Workspace details')">
                    <dl class="space-y-4 text-sm">
                        <div><dt class="text-xs text-slate-500 dark:text-slate-400">{{ __('Account') }}</dt><dd class="mt-1 break-all font-medium">{{ $dashboardUser->email }}</dd></div>
                        <div><dt class="text-xs text-slate-500 dark:text-slate-400">{{ __('Roles') }}</dt><dd class="mt-1 break-words font-medium">{{ $dashboardRoles->join(', ') ?: __('No roles assigned') }}</dd></div>
                        <div><dt class="text-xs text-slate-500 dark:text-slate-400">{{ __('Primary database') }}</dt><dd class="mt-1 break-words font-medium">{{ $primaryDatabase?->name ?? __('Not provisioned') }}</dd></div>
                    </dl>
                    <p class="mt-5 rounded-lg bg-slate-50 p-3 text-xs leading-5 text-slate-500 dark:bg-slate-800 dark:text-slate-400">{{ __('Database access requires both an active database and a grant to your account.') }}</p>
                </x-ui.card>
            </div>
        </div>
    </div>
@endsection
