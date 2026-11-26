@extends('layouts.tenant')

@section('title', __('Dashboard'))
@section('heading', $tenant?->name ?? __('Dashboard'))
@section('subtitle', __('Your workspace at a glance.'))
@section('actions')
    @if ($selectedOperationalDatabase && tenant_can('materials.view'))
        <x-ui.button :href="route('tenant.materials.index', ['view' => 'tree'])" icon="diagram-3">{{ __('Materials tree') }}</x-ui.button>
    @endif
@endsection

@section('content')
    <div class="space-y-3">
        @if ($selectedOperationalDatabase)
            <div class="flex flex-wrap gap-2">
                @foreach ([
                    ['documents.create', 'tenant.documents.create', [], 'New invoice draft', 'receipt'],
                    ['stock.receipt', 'tenant.stock.create', ['kind' => 'receipt'], 'Receive stock', 'boxes'],
                    ['customer-orders.review', 'tenant.customer-orders.index', [], 'Pending review', 'clipboard-check'],
                    ['manufacturing.create', 'tenant.manufacturing.create', [], 'New production', 'gear'],
                    ['materials.create', 'tenant.materials.create', [], 'New material', 'box-seam'],
                    ['ledgers.view', 'tenant.ledgers.index', [], 'Cash ledger', 'journal-text'],
                ] as [$ability, $route, $parameters, $label, $icon])
                    @continue(!tenant_can($ability))
                    <x-ui.button size="sm" variant="secondary" :href="route($route, $parameters)" :icon="$icon">{{ __($label) }}</x-ui.button>
                @endforeach
            </div>
        @endif
        <x-ui.dashboard-section :title="__('Welcome back, :name.', ['name' => $dashboardUser->name])" :open="false">
            <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                <p><span class="text-slate-500 dark:text-slate-400">{{ __('Current operational database') }}:</span> <strong>{{ $selectedOperationalDatabase?->name ?? __('No database selected') }}</strong></p>
                @unless ($selectedOperationalDatabase)
                    <p class="text-slate-500 dark:text-slate-400">{{ tenant_can('databases.select') ? __('Select a database below to start working with its records.') : __('Contact your administrator to enable access to the active workspace database.') }}</p>
                @endunless
            </div>
            <dl class="mt-3 grid gap-3 border-t border-slate-200 pt-3 text-sm dark:border-slate-800 sm:grid-cols-3">
                <div><dt class="text-xs text-slate-500 dark:text-slate-400">{{ __('Accessible operational databases') }}</dt><dd class="mt-1 font-semibold tabular-nums">{{ number_format($accessibleOperationalDatabaseCount) }}</dd></div>
                <div><dt class="text-xs text-slate-500 dark:text-slate-400">{{ __('Storage used') }}</dt><dd class="mt-1 font-semibold tabular-nums">{{ number_format($accessibleStorageBytes / 1048576, 3) }} MB</dd></div>
                <div><dt class="text-xs text-slate-500 dark:text-slate-400">{{ $canManageUsers ? __('Active team members') : __('Assigned roles') }}</dt><dd class="mt-1 font-semibold tabular-nums">{{ number_format($canManageUsers ? $activeUserCount : $dashboardRoles->count()) }}</dd></div>
            </dl>
        </x-ui.dashboard-section>
        
        <div class="grid items-start gap-3">
            <div class="space-y-3">
                <x-ui.dashboard-section :title="__('Quick navigation')" :open="false">
                    @if ($selectedOperationalDatabase)
                        <div x-data="dashboardSearch(@js(route('tenant.dashboard.search')), @js($searchTerm ?? old('search', '')), @js(['loading' => __('Searching records…'), 'short' => __('Type at least 2 characters to search.'), 'error' => __('Search is unavailable. Try again.')]))">
                        <form @submit.prevent="run()" method="GET" action="{{ route('tenant.dashboard.search') }}" class="flex flex-wrap items-end gap-2">
                            <div class="min-w-0 flex-1"><x-ui.input name="search" x-ref="input" x-model="query" @input="schedule($event.target.value)" @keydown.escape.prevent="clear()" :label="__('Find a record')" :value="$searchTerm ?? old('search')" :placeholder="__('Search by name, code, reference or record ID')" minlength="2" maxlength="100" required icon="search" /></div>
                            <x-ui.button type="submit" icon="search">{{ __('Search') }}</x-ui.button>
                            <x-ui.button :href="route('tenant.dashboard')" @click.prevent="clear()" variant="ghost">{{ __('Clear') }}</x-ui.button>
                        </form>
                        <div x-show="!active">
                        @isset ($searchGroups)
                            @include('tenant.partials.dashboard-search-results')
                        @else
                            <p class="mt-3 text-xs text-slate-500 dark:text-slate-400">{{ __('Search your active database, then open a matching record directly.') }}</p>
                        @endisset
                        </div>
                        <div x-cloak x-show="active" :aria-busy="status === 'loading'" aria-live="polite">
                            <p x-show="message" x-text="message" class="mt-3 text-sm text-slate-500 dark:text-slate-400" :role="status === 'error' ? 'alert' : 'status'"></p>
                            <div x-html="html"></div>
                        </div>
                        </div>
                    @else
                        <p class="text-sm text-slate-500 dark:text-slate-400">{{ __('Select an accessible operational database to search its records.') }}</p>
                    @endif
                </x-ui.dashboard-section>

               

                <x-ui.dashboard-section :title="__('Quick actions')" :open="false">
                    @php
                        $quickActions = [];
                        if ($selectedOperationalDatabase) {
                            foreach ([
                                ['documents.view', 'tenant.documents.index', 'Purchases and sales', 'receipt'],
                                ['inventories.view', 'tenant.inventories.index', 'Inventories', 'buildings'],
                                ['cashiers.view', 'tenant.cashiers.index', 'Cashiers', 'safe'],
                                ['partners.view', 'tenant.partners.index', 'Partners', 'people'],
                                ['manufacturing.view', 'tenant.manufacturing.index', 'Manufacturing', 'gear'],
                                ['accounting.view', 'tenant.accounting.index', 'Accounting', 'journal-text'],
                                ['budgets.view', 'tenant.budgets.index', 'Financial position', 'bar-chart'],
                            ] as [$ability, $route, $label, $icon]) {
                                if (tenant_can($ability)) {
                                    $quickActions[] = ['route' => $route, 'label' => __($label), 'hint' => __('Open this module in your active operational database.'), 'icon' => $icon];
                                }
                            }
                        }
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
                            <div class="flex items-start justify-between gap-2 rounded-lg border border-slate-200 px-3 py-2 dark:border-slate-700"><a href="{{ route($action['route']) }}" class="flex min-w-0 flex-1 items-center gap-2 hover:text-accent">
                                <x-ui.icon :name="$action['icon']" class="text-lg text-primary" /><p class="text-sm font-medium">{{ $action['label'] }}</p>
                            </a><x-ui.help :text="$action['hint']" :label="$action['label']" /></div>
                        @endforeach
                    </div>
                </x-ui.dashboard-section>
            </div>

            <div class="space-y-3">
                @if ($canManageUsers)
                    <x-ui.dashboard-section :title="__('Team overview')" :open="false">
                        <dl class="space-y-4 text-sm">
                            <div class="flex items-center justify-between gap-3"><dt class="text-slate-500 dark:text-slate-400">{{ __('Active') }}</dt><dd class="font-semibold tabular-nums">{{ number_format($activeUserCount) }}</dd></div>
                            <div class="flex items-center justify-between gap-3"><dt class="text-slate-500 dark:text-slate-400">{{ __('Suspended') }}</dt><dd class="font-semibold tabular-nums">{{ number_format($suspendedUserCount) }}</dd></div>
                        </dl>
                        <div class="mt-5"><x-ui.button :href="route('tenant.users.create')" variant="secondary" size="sm" icon="person-plus">{{ __('New user') }}</x-ui.button></div>
                    </x-ui.dashboard-section>
                @endif

            </div>
            
            @include('tenant.partials.app-setup')
            
             @can('databases.view')
                <x-ui.dashboard-section :title="__('Your operational databases')" :open="false">
                    <div class="mb-2"><x-ui.button :href="route('tenant.operational-databases.index')" variant="ghost" size="sm">{{ __('View all databases') }}</x-ui.button></div>
                    <ul class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($dashboardDatabases as $database)
                            <li class="flex flex-wrap items-center justify-between gap-3 p-4 sm:px-5">
                                <div class="flex min-w-0 flex-1 items-center gap-3">
                                    <span class="shrink-0 rounded-lg bg-slate-100 p-3 dark:bg-slate-800"><x-ui.icon name="database" /></span>
                                    <div class="min-w-0"><p class="break-words text-sm font-semibold">{{ $database->name }}</p><p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ strtoupper($database->driver->value) }} · {{ number_format($database->size_bytes / 1048576, 3) }} MB @if ($database->is_default) · {{ __('Default') }} @endif</p></div>
                                </div>
                                @if ($selectedOperationalDatabase?->id === $database->id)
                                    <x-ui.badge tone="success">{{ __('Selected') }}</x-ui.badge>
                                @elseif (tenant_can('databases.select'))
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
                                <x-ui.help :text="__('Ask your administrator to grant access to an active operational database.')" />
                                @can('databases.select')
                                    <div class="mt-4"><x-ui.button :href="route('tenant.database-management.index')" variant="secondary">{{ __('Manage databases') }}</x-ui.button></div>
                                @endcan
                            </li>
                        @endforelse
                    </ul>
                    @if ($accessibleOperationalDatabaseCount > $dashboardDatabases->count())
                        <div class="mt-2"><p class="text-xs text-slate-500 dark:text-slate-400">{{ __('Showing :shown of :total databases.', ['shown' => $dashboardDatabases->count(), 'total' => $accessibleOperationalDatabaseCount]) }}</p></div>
                    @endif
                </x-ui.dashboard-section>
                @endcan
        </div>
    </div>
@endsection
