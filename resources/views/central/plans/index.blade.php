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
                <x-ui.table.heading>{{ __('Limits') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Features') }}</x-ui.table.heading>
                <x-ui.table.heading align="end">{{ __('Subscriptions') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Status') }}</x-ui.table.heading>
                <x-ui.table.heading align="end">{{ __('Actions') }}</x-ui.table.heading>
            </tr>
        </x-slot:head>

        @forelse ($plans as $plan)
            @php
                $limits = $templateLimits[$plan->id];
                $features = $plan->features();

            @endphp

            <x-ui.table.row>
                <x-ui.table.cell class="min-w-40">
                    <a href="{{ route('central.plans.edit', $plan) }}" class="font-semibold hover:text-primary focus-visible:outline focus-visible:outline-2 focus-visible:outline-primary">{{ $plan->name }}</a>
                    <span class="mt-1 block font-mono text-xs text-slate-500 dark:text-slate-400">{{ $plan->slug }}</span>

                    @if ($plan->is_system_default)
                        <div class="mt-2"><x-ui.badge tone="primary" class="whitespace-nowrap">{{ __('system default') }}</x-ui.badge></div>
                    @endif

                    @if ($plan->parent_id !== null)
                        <div class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">
                            {{ __('inherits') }} {{ $plan->parent?->name ?? __('a missing template') }}
                        </div>
                    @endif
                </x-ui.table.cell>

                <x-ui.table.cell class="min-w-64">
                    <dl class="space-y-1.5 text-xs">
                        @forelse ($limits as $key => $value)
                            <div class="flex items-baseline justify-between gap-4">
                                <dt class="text-slate-500 dark:text-slate-400">{{ \App\Enums\PlanLimit::from($key)->label() }}</dt>
                                <dd class="font-semibold tabular-nums text-slate-900 dark:text-slate-100">{{ number_format((float) $value, is_float($value) && floor($value) !== $value ? 2 : 0) }}</dd>
                            </div>
                        @empty
                            <div class="text-slate-500 dark:text-slate-400">{{ $plan->parent_id ? __('Inherited from parent') : __('Default limits apply') }}</div>
                        @endforelse
                    </dl>
                </x-ui.table.cell>
                <x-ui.table.cell class="min-w-44 max-w-xs">
                    <div class="flex flex-wrap gap-1.5">
                        @forelse ($features as $key => $definition)
                            <x-ui.badge :tone="($definition['enabled'] ?? false) ? 'success' : 'neutral'" class="break-all"
                                        :icon="($definition['enabled'] ?? false) ? 'check-lg' : 'x-lg'">
                                {{ $key }} · {{ ($definition['enabled'] ?? false) ? __('Granted') : __('Denied') }}
                            </x-ui.badge>
                        @empty
                            <span class="text-xs text-slate-500 dark:text-slate-400">{{ $plan->parent_id ? __('Inherited from parent') : __('No features declared') }}</span>
                        @endforelse
                    </div>
                </x-ui.table.cell>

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
