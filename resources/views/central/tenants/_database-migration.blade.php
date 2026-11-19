@if ($database->type === \App\Enums\DatabaseType::OPERATIONAL)
    @php
        $migration = $database->latestMigration;
        $pending = $migration && in_array($migration->status, ['queued', 'running', 'recovery_required'], true);
        $eligible = $tenant->operational_database_driver === \App\Enums\DatabaseDriver::MYSQL
            && $database->driver === \App\Enums\DatabaseDriver::SQLITE
            && in_array($database->status, [\App\Enums\DatabaseStatus::ACTIVE, \App\Enums\DatabaseStatus::ARCHIVED], true)
            && ! in_array($tenant->status, [\App\Enums\TenantStatus::DELETING, \App\Enums\TenantStatus::DELETED], true);
    @endphp
    <div class="space-y-2">
        @if ($migration)
            <x-ui.badge :tone="$migration->status === 'completed' ? 'success' : 'warning'">
                {{ __('tenant-driver.migration_status_'.$migration->status) }}
            </x-ui.badge>
            @if (in_array($migration->status, ['failed', 'recovery_required'], true))
                <p class="max-w-xs text-xs text-slate-600 dark:text-slate-400">{{ __('tenant-driver.migration_'.$migration->status.'_help') }}</p>
                @if ($migration->error)
                    <p class="max-w-xs break-words text-xs text-slate-600 dark:text-slate-400">{{ $migration->error }}</p>
                @endif
            @endif
        @endif
        @if ($eligible && ! $pending)
            <form method="POST" action="{{ route('central.tenants.databases.migrate', [$tenant, $database]) }}"
                data-confirm="{{ __('tenant-driver.migration_confirm', ['name' => $database->name]) }}">
                @csrf
                <x-ui.button type="submit" variant="secondary" size="sm">{{ __('tenant-driver.migrate') }}</x-ui.button>
            </form>
        @elseif ($database->driver === \App\Enums\DatabaseDriver::SQLITE && ! $pending && $tenant->operational_database_driver !== \App\Enums\DatabaseDriver::MYSQL)
            <span class="text-xs text-slate-600 dark:text-slate-400">{{ __('tenant-driver.migration_set_driver') }}</span>
        @endif
    </div>
@else
    <span class="text-slate-500">—</span>
@endif
