@extends('layouts.central')

@section('title', __('Plan catalogue'))
@section('heading', __('Plan catalogue'))

@section('subtitle', __('Create and manage the plans available to tenants.'))

@section('actions')
    <x-ui.button :href="route('central.plans.create')" icon="plus-lg">{{ __('New plan') }}</x-ui.button>
@endsection

@section('content')
    <div class="space-y-4">
    <x-ui.table.toolbar />
    <x-ui.table>
        <x-slot:head>
            <tr>
                <x-ui.table.heading sort="name">{{ __('Plan') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Declares') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Features') }}</x-ui.table.heading>
                <x-ui.table.heading align="end">{{ __('Subscriptions') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Status') }}</x-ui.table.heading>
                <x-ui.table.heading align="end">{{ __('Actions') }}</x-ui.table.heading>
            </tr>
        </x-slot:head>

        @forelse ($plans as $plan)
            @php
                $limits = $plan->limits();
                $features = $plan->features();

                $limitSummary = $limits === []
                    ? __('inherits everything')
                    : collect($limits)->map(fn ($value, $key): string => __($key).' = '.$value)->implode(', ');

                // An explicit deny is shown as such: a child that writes
                // `false` is overriding its parent, not staying silent.
                $featureSummary = $features === []
                    ? __('inherits everything')
                    : collect($features)->map(
                        fn ($definition, $key): string => ($definition['enabled'] ?? false)
                            ? $key
                            : __('no').' '.$key
                    )->implode(', ');
            @endphp

            <x-ui.table.row>
                <x-ui.table.cell>
                    <a href="{{ route('central.plans.edit', $plan) }}" class="font-semibold hover:text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary">{{ $plan->name }}</a>
                    <span class="mt-1 block font-mono text-xs text-slate-500 dark:text-slate-400">{{ $plan->slug }}</span>

                    @if ($plan->is_system_default)
                        <x-ui.badge tone="primary" class="ms-2">{{ __('system default') }}</x-ui.badge>
                    @endif

                    @if ($plan->parent_id !== null)
                        <div class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                            {{ __('inherits') }} {{ $plan->parent?->name ?? __('a missing template') }}
                        </div>
                    @endif
                </x-ui.table.cell>

                <x-ui.table.cell muted class="min-w-48 max-w-sm break-words">{{ $limitSummary }}</x-ui.table.cell>
                <x-ui.table.cell muted class="min-w-48 max-w-sm break-words">{{ $featureSummary }}</x-ui.table.cell>

                <x-ui.table.cell numeric>{{ $plan->subscriptions_count }}</x-ui.table.cell>

                <x-ui.table.cell>
                    <x-ui.badge :tone="$plan->is_active ? 'success' : 'neutral'">
                        {{ __($plan->is_active ? 'active' : 'retired') }}
                    </x-ui.badge>
                </x-ui.table.cell>

                <x-ui.table.actions>
                    <x-ui.table.action :href="route('central.plans.edit', $plan)" icon="pencil">{{ __('Edit') }}</x-ui.table.action>

                    <form
                        method="POST"
                        action="{{ $plan->is_active ? route('central.plans.retire', $plan) : route('central.plans.restore', $plan) }}"
                        data-confirm="{{ $plan->is_active ? __('Retire plan :name?', ['name' => $plan->name]) : __('Restore plan :name?', ['name' => $plan->name]) }}"
                    >
                        @csrf
                        <x-ui.table.action type="submit" :icon="$plan->is_active ? 'archive' : 'arrow-counterclockwise'" :destructive="$plan->is_active">
                            {{ __($plan->is_active ? 'Retire' : 'Restore') }}
                        </x-ui.table.action>
                    </form>
                </x-ui.table.actions>
            </x-ui.table.row>
        @empty
            <x-ui.table.row>
                <x-ui.table.cell colspan="6">
                    <x-ui.empty-state icon="card-checklist" :title="__('No plans yet.')">
                        {{ __('Create the first template to have something to subscribe a tenant to.') }}
                        <x-slot:action>
                            <x-ui.button :href="route('central.plans.create')" icon="plus-lg" size="sm">{{ __('New plan') }}</x-ui.button>
                        </x-slot:action>
                    </x-ui.empty-state>
                </x-ui.table.cell>
            </x-ui.table.row>
        @endforelse
    </x-ui.table>
    <x-ui.table.pagination :paginator="$plans" />
    </div>
@endsection
