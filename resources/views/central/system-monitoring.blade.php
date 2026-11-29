@extends('layouts.central')

@section('title', __('monitoring.title'))
@section('heading', __('monitoring.title'))

@section('actions')
    @if (\Illuminate\Support\Facades\Route::has('telescope'))
        <x-ui.button :href="route('telescope')" variant="secondary">{{ __('Laravel Telescope') }}</x-ui.button>
    @endif
@endsection

@section('content')
    @php
        $tones = ['healthy' => 'success', 'degraded' => 'warning', 'down' => 'danger', 'unknown' => 'neutral'];
        $formatTime = fn (int $timestamp) => \Carbon\CarbonImmutable::createFromTimestamp($timestamp, config('app.timezone'))->format('Y-m-d H:i T');
    @endphp

    <div class="space-y-6">
        <section aria-labelledby="platform-health" class="space-y-3">
            <h2 id="platform-health" class="text-lg font-semibold">{{ __('monitoring.platform_health') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                @foreach (['central_database' => $databaseStatus, 'scheduler' => $schedulerStatus] as $check => $status)
                    <x-ui.card>
                        <div class="flex items-center justify-between gap-3">
                            <h3 class="font-medium">{{ __('monitoring.'.$check) }}</h3>
                            <x-ui.badge :tone="$tones[$status]">{{ __('monitoring.'.$status) }}</x-ui.badge>
                        </div>
                        <p class="mt-2 text-sm text-slate-500 dark:text-slate-400">
                            {{ $checkedAt === null ? __('monitoring.no_snapshot') : __('monitoring.last_checked', ['time' => $formatTime($checkedAt)]) }}
                        </p>
                    </x-ui.card>
                @endforeach
            </div>
        </section>

        <section aria-labelledby="request-metrics" class="space-y-3">
            <div>
                <h2 id="request-metrics" class="text-lg font-semibold">{{ __('monitoring.request_metrics') }}</h2>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ __('monitoring.request_metrics_window') }}</p>
            </div>
            @if ($requestMetrics === null)
                <x-ui.card>{{ __('monitoring.request_metrics_unavailable') }}</x-ui.card>
            @else
                <x-ui.table :label="__('monitoring.request_metrics')">
                    <x-slot:head>
                        <tr>
                            <x-ui.table.heading>{{ __('monitoring.route_group') }}</x-ui.table.heading>
                            <x-ui.table.heading align="end">{{ __('monitoring.requests') }}</x-ui.table.heading>
                            <x-ui.table.heading align="end">{{ __('monitoring.server_error_rate') }}</x-ui.table.heading>
                            <x-ui.table.heading align="end">{{ __('monitoring.p95_response_time') }}</x-ui.table.heading>
                            <x-ui.table.heading align="end">{{ __('monitoring.p95_session_update') }}</x-ui.table.heading>
                        </tr>
                    </x-slot:head>
                    @foreach ($requestMetrics as $group => $metrics)
                        <x-ui.table.row>
                            <x-ui.table.cell>{{ __('monitoring.request_groups.'.$group) }}</x-ui.table.cell>
                            <x-ui.table.cell numeric>{{ number_format($metrics['requests']) }}</x-ui.table.cell>
                            <x-ui.table.cell numeric>{{ $metrics['error_rate'] === null ? '—' : number_format($metrics['error_rate'], 2).'%' }}</x-ui.table.cell>
                            <x-ui.table.cell numeric>
                                @if ($metrics['p95_ms'] === null)
                                    —
                                @else
                                    {{ $metrics['p95_overflow'] ? '>' : '≈' }} {{ __('monitoring.milliseconds', ['value' => number_format($metrics['p95_ms'])]) }}
                                @endif
                            </x-ui.table.cell>
                            <x-ui.table.cell numeric>
                                @if (isset($metrics['session_p95_ms']))
                                    {{ $metrics['session_p95_overflow'] ? '>' : '≈' }} {{ __('monitoring.milliseconds', ['value' => number_format($metrics['session_p95_ms'])]) }}
                                    <span class="block text-xs text-slate-500 dark:text-slate-400">{{ __('monitoring.session_update_samples', ['count' => number_format($metrics['session_updates'])]) }}</span>
                                @else
                                    —
                                @endif
                            </x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            @endif
        </section>

        <section aria-labelledby="queue-status" class="space-y-3">
            <h2 id="queue-status" class="text-lg font-semibold">{{ __('monitoring.queue_status') }}</h2>
            <x-ui.table :label="__('monitoring.queue_status')">
                <x-slot:head>
                    <tr>
                        <x-ui.table.heading>{{ __('monitoring.queue') }}</x-ui.table.heading>
                        <x-ui.table.heading>{{ __('monitoring.status') }}</x-ui.table.heading>
                        <x-ui.table.heading>{{ __('monitoring.ready_jobs') }}</x-ui.table.heading>
                        <x-ui.table.heading>{{ __('monitoring.oldest_ready') }}</x-ui.table.heading>
                        <x-ui.table.heading>{{ __('monitoring.failures_24h') }}</x-ui.table.heading>
                    </tr>
                </x-slot:head>
                @foreach ($queueNames as $name)
                    @php
                        $queue = $queues[$name] ?? null;
                        $status = ($queue['wait'] ?? 0) >= $queueWaitWarning || ($queue['failures'] ?? 0) > 0
                            ? 'degraded'
                            : (isset($queue['failures']) ? 'healthy' : 'unknown');
                    @endphp
                    <x-ui.table.row>
                        <x-ui.table.cell>{{ __('monitoring.'.$name) }}</x-ui.table.cell>
                        <x-ui.table.cell><x-ui.badge :tone="$tones[$status]">{{ __('monitoring.'.$status) }}</x-ui.badge></x-ui.table.cell>
                        <x-ui.table.cell>{{ $queue['pending'] ?? __('monitoring.unknown') }}</x-ui.table.cell>
                        <x-ui.table.cell>
                            @if ($queue === null)
                                {{ __('monitoring.unknown') }}
                            @elseif ($queue['wait'] === null)
                                {{ __('monitoring.no_ready_jobs') }}
                            @else
                                {{ __('monitoring.wait_duration', ['minutes' => intdiv($queue['wait'], 60), 'seconds' => $queue['wait'] % 60]) }}
                            @endif
                        </x-ui.table.cell>
                        <x-ui.table.cell>{{ $queue['failures'] ?? __('monitoring.unknown') }}</x-ui.table.cell>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table>
        </section>

        <section aria-labelledby="tenant-issues" class="space-y-3">
            <h2 id="tenant-issues" class="text-lg font-semibold">{{ __('monitoring.tenant_issues') }}</h2>
            @if (empty($issues))
                <x-ui.card>{{ $issues === null ? __('monitoring.issues_unknown') : __('monitoring.no_issues') }}</x-ui.card>
            @else
                <x-ui.table :label="__('monitoring.tenant_issues')">
                    <x-slot:head>
                        <tr>
                            <x-ui.table.heading>{{ __('monitoring.tenant') }}</x-ui.table.heading>
                            <x-ui.table.heading>{{ __('monitoring.issue') }}</x-ui.table.heading>
                            <x-ui.table.heading>{{ __('monitoring.since') }}</x-ui.table.heading>
                        </tr>
                    </x-slot:head>
                    @foreach ($issues as $issue)
                        <x-ui.table.row>
                            <x-ui.table.cell>
                                <a class="font-medium text-accent underline" href="{{ route('central.tenants.show', $issue['tenant_id']) }}">{{ $issue['tenant'] }}</a>
                                @if ($issue['database'] !== null)
                                    <a class="mt-1 block text-accent underline" href="{{ route('central.tenants.databases.index', ['tenant' => $issue['tenant_id'], 'search' => $issue['database']]) }}">{{ $issue['database'] }}</a>
                                @endif
                            </x-ui.table.cell>
                            <x-ui.table.cell>
                                <x-ui.badge :tone="$issue['type'] === 'provisioning_stalled' ? 'warning' : 'danger'">{{ __('monitoring.'.$issue['type']) }}</x-ui.badge>
                            </x-ui.table.cell>
                            <x-ui.table.cell>{{ $formatTime($issue['since']) }}</x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                    @if ($moreIssues)
                        <x-slot:footer>{{ __('monitoring.more_issues', ['count' => count($issues)]) }}</x-slot:footer>
                    @endif
                </x-ui.table>
            @endif
        </section>
    </div>
@endsection
