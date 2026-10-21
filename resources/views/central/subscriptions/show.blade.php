@extends('layouts.central')

@section('heading', __('Subscription'))

@section('subtitle', $tenant->name)

@section('crumbs')
    <li><a href="{{ route('central.tenants.index') }}">{{ __('Tenants') }}</a></li>
    <li><a href="{{ route('central.tenants.show', $tenant) }}">{{ $tenant->name }}</a></li>
@endsection

@section('actions')
    <x-ui.button :href="route('central.tenants.show', $tenant)" variant="secondary" icon="arrow-left">{{ __('Back to tenant') }}</x-ui.button>
@endsection

@section('content')
    @php
        $statusTone = match ($subscription?->status?->value) {
            'active' => 'success',
            'grace' => 'warning',
            'expired' => 'danger',
            default => 'neutral',
        };
    @endphp

    <div class="space-y-6">
        <x-ui.card :title="__('Current subscription')"
                   :subtitle="__('The row that binds this tenant. Everything else on this page is layered on top of it.')">
            @if ($subscription === null)
                <x-ui.alert type="warning">
                    This tenant has no subscription, so it fails closed: what it already has
                    stays readable, but nothing can be provisioned until one is bound.
                </x-ui.alert>
            @else
                <dl class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('Plan') }}</dt>
                        <dd class="mt-1 text-sm font-medium">
                            {{ $plan?->name ?? __('a missing template') }}
                            @if ($plan !== null)
                                <span class="ms-2 font-mono text-xs text-slate-500 dark:text-slate-400">{{ $plan->slug }}</span>
                            @endif
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('Status') }}</dt>
                        <dd class="mt-1">
                            <x-ui.badge :tone="$statusTone">{{ __($subscription->status->value) }}</x-ui.badge>

                            <x-ui.badge :tone="$subscription->allowsWrite() ? 'success' : 'danger'" class="ms-1">
                                {{ $subscription->allowsWrite() ? 'writes allowed' : 'read-only' }}
                            </x-ui.badge>
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('Term') }}</dt>
                        <dd class="mt-1 text-sm">
                            {{ $subscription->starts_at?->toFormattedDateString() ?? '—' }}
                            <span class="mx-1 text-slate-400">→</span>
                            {{ $subscription->ends_at?->toFormattedDateString() ?? __('perpetual') }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('Grace until') }}</dt>
                        <dd class="mt-1 text-sm">
                            {{ $subscription->grace_ends_at?->toFormattedDateString() ?? '—' }}
                        </dd>
                    </div>

                    @if ($subscription->supersedes_id !== null)
                        <div class="sm:col-span-2">
                            <dt class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('Supersedes') }}</dt>
                            <dd class="mt-1 font-mono text-xs text-slate-500 dark:text-slate-400">
                                {{ $subscription->supersedes_id }}
                            </dd>
                        </div>
                    @endif
                </dl>
            @endif
        </x-ui.card>

        <x-ui.card :title="__('Effective entitlements')"
                   :subtitle="__('What the template says against what this tenant actually gets — the overrides and extensions are where the two part company.')">
            @if ($limitRows === [])
                <x-ui.empty-state icon="infinity" :title="__('Nothing is capped for this tenant.')" compact />
            @else
                <x-ui.table>
                    <x-slot:head>
                        <tr>
                            <x-ui.table.heading>{{ __('Limit') }}</x-ui.table.heading>
                            <x-ui.table.heading numeric>{{ __('Template') }}</x-ui.table.heading>
                            <x-ui.table.heading numeric>{{ __('Override') }}</x-ui.table.heading>
                            <x-ui.table.heading numeric>{{ __('Extensions') }}</x-ui.table.heading>
                            <x-ui.table.heading numeric>{{ __('Effective') }}</x-ui.table.heading>
                        </tr>
                    </x-slot:head>

                    @foreach ($limitRows as $row)
                        <x-ui.table.row>
                            <x-ui.table.cell>
                                <span class="font-medium">{{ $row['label'] }}</span>
                                <span class="block font-mono text-xs text-slate-500 dark:text-slate-400">{{ $row['key'] }}</span>
                            </x-ui.table.cell>

                            <x-ui.table.cell numeric muted>{{ $row['template'] ?? '—' }}</x-ui.table.cell>
                            <x-ui.table.cell numeric>{{ $row['override'] ?? '—' }}</x-ui.table.cell>
                            <x-ui.table.cell numeric>{{ $row['delta'] > 0 ? '+'.$row['delta'] : '—' }}</x-ui.table.cell>
                            <x-ui.table.cell numeric class="font-semibold">
                                {{ $row['effective'] ?? __('unbounded') }}
                            </x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.card>

        @php
            // Array access, not `old('features.…')`: feature keys are dotted, and
            // dot notation would look for a nested path that does not exist.
            $oldLimits = is_array(old('limits')) ? old('limits') : [];
            $oldFeatures = is_array(old('features')) ? old('features') : [];

            $overrides = $subscription?->overrides_json ?? [];
            $featureOverrides = $subscription?->feature_overrides_json ?? [];

            $limitKeyOptions = collect($limitKeys)->mapWithKeys(
                fn ($limit): array => [$limit->value => $limit->value]
            )->all();
            $featureKeyOptions = array_combine($featureKeys, $featureKeys);
        @endphp

        <x-ui.card :title="__('Bind to a plan')"
                   :subtitle="__('The plan this tenant is on, plus the term and anything negotiated on top of it.')">
            <form method="POST" action="{{ route('central.subscriptions.store', $tenant) }}" class="space-y-4">
                @csrf

                <div class="grid gap-4 sm:grid-cols-3">
                    <x-ui.select name="plan_id" :label="__('Plan')" :options="$planOptions" :selected="old('plan_id', $plan?->id)"
                                 required />

                    <x-ui.input name="starts_at" type="date" :label="__('Starts')"
                                :value="old('starts_at', $subscription?->starts_at?->toDateString())" />

                    <x-ui.input name="ends_at" type="date" :label="__('Ends')"
                                :value="old('ends_at', $subscription?->ends_at?->toDateString())"
                                :hint="__('Blank means perpetual.')" />
                </div>

                @if ($limitKeys !== [])
                    <div>
                        <p class="mb-2 text-xs font-medium uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('Limit overrides') }}</p>

                        <div class="grid gap-4 sm:grid-cols-2">
                            @foreach ($limitKeys as $limit)
                                <x-ui.input
                                    :name="'limits['.$limit->value.']'"
                                    :label="__($limit->value)"
                                    type="number"
                                    min="0"
                                    step="1"
                                    :value="$oldLimits[$limit->value] ?? $overrides[$limit->value] ?? ''"
                                    :hint="__('Blank inherits the plan\'s value.')"
                                />
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($featureKeys !== [])
                    <div>
                        <p class="mb-2 text-xs font-medium uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('Feature overrides') }}</p>

                        <div class="grid gap-4 sm:grid-cols-2">
                            @foreach ($featureKeys as $key)
                                @php
                                    $override = $featureOverrides[$key] ?? null;
                                    $current = $oldFeatures[$key]
                                        ?? ($override === null ? '' : ($override ? '1' : '0'));
                                @endphp

                                <x-ui.select
                                    :name="'features['.$key.']'"
                                    :id="'override-'.str_replace('.', '-', $key)"
                                    :label="$key"
                                    :selected="$current"
                                    :options="['' => __('Use the plan'), '1' => __('Force allow'), '0' => __('Opt out')]"
                                />
                            @endforeach
                        </div>
                    </div>
                @endif

                <x-ui.button type="submit" icon="check-lg">
                    {{ $subscription === null ? 'Bind subscription' : 'Re-bind (supersedes the current row)' }}
                </x-ui.button>

                @if ($subscription !== null)
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        Re-binding writes a new row and marks the current one superseded.
                        The old row is kept — nothing is ever deleted.
                    </p>
                @endif
            </form>
        </x-ui.card>

        {{--
            Extensions are three separate forms rather than one form with a mode
            switch: each writes a different kind of row, and a single "kind"
            dropdown would push that branching into both the view and the
            controller for no gain.
        --}}
        @if ($subscription !== null)
        <div class="grid gap-6 lg:grid-cols-3">
            <x-ui.card :title="__('Extend the term')"
                       :subtitle="__('Days added on top of the paid term. The binding itself is untouched.')">
                <form method="POST" action="{{ route('central.subscriptions.extend-time', $tenant) }}" class="space-y-3">
                    @csrf

                    <x-ui.input name="extra_days" type="number" min="1" max="3650" :label="__('Extra days')"
                                :value="old('extra_days', 30)" required />

                    <x-ui.input name="ends_at" type="date" :label="__('Or set a new end date')" :value="old('ends_at')" />

                    <x-ui.input name="reason" :label="__('Reason')" :value="old('reason')" />

                    <x-ui.button type="submit" variant="secondary" size="sm" class="w-full" icon="calendar-plus">{{ __('Extend time') }}</x-ui.button>
                </form>
            </x-ui.card>

            <x-ui.card :title="__('Grant a feature')"
                       :subtitle="__('A one-off grant on top of the plan, without rebinding the tenant.')">
                @if ($featureKeys === [])
                    <x-ui.alert type="info" class="mb-3">{{ __('Define a feature first — grants are validated against the catalogue.') }}</x-ui.alert>

                    <x-ui.button :href="route('central.features.create')" variant="secondary" size="sm" class="w-full">{{ __('Add a feature') }}</x-ui.button>
                @else
                    <form method="POST" action="{{ route('central.subscriptions.extend-feature', $tenant) }}" class="space-y-3">
                        @csrf

                        <x-ui.select name="feature_key" :label="__('Feature')" :options="$featureKeyOptions"
                                     :selected="old('feature_key')" required />

                        <x-ui.input name="ends_at" type="date" :label="__('Until')" :value="old('ends_at')"
                                    :hint="__('Blank = permanent grant.')" />

                        <x-ui.input name="reason" :label="__('Reason')" :value="old('reason')" />

                        <x-ui.button type="submit" variant="secondary" size="sm" class="w-full" icon="unlock">{{ __('Grant feature') }}</x-ui.button>
                    </form>
                @endif
            </x-ui.card>

            <x-ui.card :title="__('Raise a limit')"
                       :subtitle="__('Additive only. To lower a limit, use the override in the binding form.')">
                <form method="POST" action="{{ route('central.subscriptions.extend-limit', $tenant) }}" class="space-y-3">
                    @csrf

                    <x-ui.select name="limit_key" :label="__('Limit')" :options="$limitKeyOptions" :selected="old('limit_key')"
                                 required />

                    <x-ui.input name="delta" type="number" min="1" step="1" :label="__('Add how much')"
                                :value="old('delta', 1)" required />

                    <x-ui.input name="ends_at" type="date" :label="__('Until')" :value="old('ends_at')"
                                :hint="__('Blank = permanent.')" />

                    <x-ui.input name="reason" :label="__('Reason')" :value="old('reason')" />

                    <x-ui.button type="submit" variant="secondary" size="sm" class="w-full" icon="plus-lg">{{ __('Raise limit') }}</x-ui.button>
                </form>
            </x-ui.card>
        </div>

        <x-ui.card :title="__('Extensions recorded')"
                   :subtitle="__('Everything recorded against the current subscription, live or lapsed.')">
            @if ($extensions->isEmpty())
                <x-ui.empty-state icon="clock-history" :title="__('No extensions on this subscription yet.')" compact />
            @else
                <x-ui.table>
                    <x-slot:head>
                        <tr>
                            <x-ui.table.heading>{{ __('Kind') }}</x-ui.table.heading>
                            <x-ui.table.heading>{{ __('Effect') }}</x-ui.table.heading>
                            <x-ui.table.heading>{{ __('Window') }}</x-ui.table.heading>
                            <x-ui.table.heading>{{ __('Reason') }}</x-ui.table.heading>
                        </tr>
                    </x-slot:head>

                    @foreach ($extensions as $extension)
                        @php
                            $effect = match ($extension->kind->value) {
                                'time' => '+'.$extension->extra_days.' day(s)',
                                'feature' => 'grants '.$extension->feature_key,
                                'limit' => '+'.$extension->limit_delta.' '.$extension->limit_key,
                                default => '—',
                            };
                        @endphp

                        <x-ui.table.row>
                            <x-ui.table.cell>
                                <x-ui.badge tone="info">{{ __($extension->kind->value) }}</x-ui.badge>
                            </x-ui.table.cell>
                            <x-ui.table.cell class="font-medium">{{ $effect }}</x-ui.table.cell>
                            <x-ui.table.cell muted>
                                {{ $extension->starts_at?->toFormattedDateString() ?? '—' }}
                                →
                                {{ $extension->ends_at?->toFormattedDateString() ?? 'permanent' }}
                            </x-ui.table.cell>
                            <x-ui.table.cell muted>{{ $extension->reason ?: '—' }}</x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.card>
        @endif

        @if ($subscription !== null)
            <x-ui.card :title="__('Cancel the subscription')"
                       :subtitle="__('Ends it now. The row is kept as billing history, and the tenant becomes read-only.')">
                <form method="POST" action="{{ route('central.subscriptions.cancel', $tenant) }}"
                      data-confirm="{{ __('Cancel this subscription? The tenant becomes read-only.') }}">
                    @csrf
                    <x-ui.button type="submit" variant="outline-danger" icon="x-circle">{{ __('Cancel subscription') }}</x-ui.button>
                </form>
            </x-ui.card>
        @endif

        <x-ui.card :title="__('History')"
                   :subtitle="__('Superseded and cancelled rows are never deleted — this is the record of what was sold.')">
            @if ($history->isEmpty())
                <x-ui.empty-state icon="clock-history" :title="__('No subscription history yet.')" compact />
            @else
                <x-ui.table>
                    <x-slot:head>
                        <tr>
                            <x-ui.table.heading>{{ __('Plan') }}</x-ui.table.heading>
                            <x-ui.table.heading>{{ __('Status') }}</x-ui.table.heading>
                            <x-ui.table.heading>{{ __('Started') }}</x-ui.table.heading>
                            <x-ui.table.heading>{{ __('Ended') }}</x-ui.table.heading>
                        </tr>
                    </x-slot:head>

                    @foreach ($history as $row)
                        <x-ui.table.row>
                            <x-ui.table.cell class="font-medium">{{ $row->plan?->name ?? __('a missing template') }}</x-ui.table.cell>

                            <x-ui.table.cell>
                                <x-ui.badge :tone="match ($row->status->value) {
                                    'active' => 'success',
                                    'grace' => 'warning',
                                    'expired' => 'danger',
                                    default => 'neutral',
                                }">
                                    {{ __($row->status->value) }}
                                </x-ui.badge>
                            </x-ui.table.cell>

                            <x-ui.table.cell muted>{{ $row->starts_at?->toFormattedDateString() ?? '—' }}</x-ui.table.cell>
                            <x-ui.table.cell muted>{{ $row->ends_at?->toFormattedDateString() ?? __('perpetual') }}</x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.card>
    </div>
@endsection