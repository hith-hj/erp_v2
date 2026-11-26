@extends('layouts.tenant')

@section('heading', __('Profile'))

@section('subtitle', __('Your account in this workspace.'))

@section('content')
    @php
        // One query serves both uses below: the role list this page displays,
        // and the admin test that gates the subscription panel.
        $roles = $user?->roles()->pluck('name') ?? collect();
        $isAdmin = $roles->contains('admin');

        // Loaded only for the role that gets to see it — a reader must not pay
        // for a query whose result is never rendered.
        $subscription = $isAdmin ? $tenant?->currentSubscription() : null;
        $plan = $subscription?->plan;

        $statusTone = match ($subscription?->status?->value) {
            'active' => 'success',
            'grace' => 'warning',
            'expired' => 'danger',
            default => 'neutral',
        };

        $limits = $effectivePlan?->limits() ?? [];
        $limitRows = [];
        foreach (\App\Enums\PlanLimit::cases() as $limit) {
            $limitRows[$limit->label()] = $limits[$limit->value] ?? null;
        }
    @endphp

    <div class="max-w-lg space-y-4">
        <x-ui.card :title="__('Account')" :subtitle="__('Your identity in this workspace.')">
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between border-b border-slate-100 pb-2 dark:border-slate-800">
                    <dt class="text-slate-500 dark:text-slate-400">{{ __('Name') }}</dt>
                    <dd class="font-medium">{{ $user?->name }}</dd>
                </div>

                <div class="flex justify-between border-b border-slate-100 pb-2 dark:border-slate-800">
                    <dt class="text-slate-500 dark:text-slate-400">{{ __('Email') }}</dt>
                    <dd class="font-medium">{{ $user?->email }}</dd>
                </div>

                <div class="flex justify-between border-b border-slate-100 pb-2 dark:border-slate-800">
                    <dt class="text-slate-500 dark:text-slate-400">{{ __('Tenant') }}</dt>
                    <dd class="font-medium">{{ $tenant?->name }}</dd>
                </div>

                <div class="flex justify-between">
                    <dt class="text-slate-500 dark:text-slate-400">{{ __('Roles') }}</dt>
                    <dd class="font-medium">{{ $roles->implode(', ') ?: __('none') }}</dd>
                </div>
                @foreach(['phone_number' => 'Phone', 'phone_number_secondary' => 'Secondary phone', 'address' => 'Address'] as $field => $label)
                    <div><dt class="text-slate-500 dark:text-slate-400">{{ __($label) }}</dt><dd class="break-words font-medium">{{ $user?->profile?->{$field} ?: __('None') }}</dd></div>
                @endforeach
            </dl>
        </x-ui.card>

        <x-ui.card :title="__('Change password')">
            <form method="POST" action="{{ route('tenant.profile.password') }}" class="space-y-3">
                @csrf
                @method('PUT')
                <x-ui.help :text="__('Changing your password signs you out on all devices. Sign in again with the new password.')" />
                <x-ui.input name="current_password" type="password" :label="__('Current password')" autocomplete="current-password" required />
                <x-ui.input name="password" type="password" :label="__('New password')" autocomplete="new-password" required />
                <x-ui.input name="password_confirmation" type="password" :label="__('Confirm new password')" autocomplete="new-password" required />
                <x-ui.button type="submit">{{ __('Change password') }}</x-ui.button>
            </form>
        </x-ui.card>

        {{--
            What this workspace is subscribed to is billing-shaped information,
            so it is shown only to the role that may act on it. Everyone else
            gets no panel at all rather than one that says "not permitted" —
            that wording would confirm the subscription exists.
        --}}
        @if ($isAdmin)
            <x-ui.card :title="__('Subscription')" :subtitle="__('The plan this workspace is currently on.')">
                @if ($subscription === null || $plan === null)
                    <x-ui.alert type="warning">{{ __('No plan is assigned to this workspace yet, so nothing can be provisioned.') }}</x-ui.alert>
                @else
                    <dl class="space-y-2 text-sm">
                        <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-2 dark:border-slate-800">
                            <dt class="text-slate-500 dark:text-slate-400">{{ __('Plan') }}</dt>
                            <dd class="text-end font-medium">
                                {{ $plan->name }}
                                <span class="ml-2 font-mono text-xs text-slate-500 dark:text-slate-400">{{ $plan->slug }}</span>
                            </dd>
                        </div>

                        <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-2 dark:border-slate-800">
                            <dt class="text-slate-500 dark:text-slate-400">{{ __('Status') }}</dt>
                            <dd><x-ui.badge :tone="$statusTone">{{ __($subscription->status->value) }}</x-ui.badge></dd>
                        </div>

                        <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-2 dark:border-slate-800">
                            <dt class="text-slate-500 dark:text-slate-400">{{ __('Term') }}</dt>
                            <dd class="text-end font-medium">
                                {{ $subscription->starts_at?->translatedFormat('j F Y') ?? '—' }}
                                <span class="mx-1 text-slate-400">→</span>
                                {{ $subscription->ends_at?->translatedFormat('j F Y') ?? __('Perpetual') }}
                            </dd>
                        </div>

                        @if ($subscription->grace_ends_at !== null)
                            <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-2 dark:border-slate-800">
                                <dt class="text-slate-500 dark:text-slate-400">{{ __('Grace until') }}</dt>
                                <dd class="font-medium">{{ $subscription->grace_ends_at->translatedFormat('j F Y') }}</dd>
                            </div>
                        @endif

                        <div class="flex justify-between">
                            <dt class="text-slate-500 dark:text-slate-400">{{ __('Writes') }}</dt>
                            <dd class="font-medium">
                                @if ($subscription->allowsWrite())
                                    <x-ui.badge tone="success">{{ __('allowed') }}</x-ui.badge>
                                @else
                                    <x-ui.badge tone="danger">{{ __('read-only') }}</x-ui.badge>
                                @endif
                            </dd>
                        </div>
                    </dl>

                    @if (array_filter($limitRows, static fn ($value): bool => $value !== null) !== [])
                        <div class="mt-4 space-y-2 border-t border-slate-100 pt-4 dark:border-slate-800">
                            <p class="text-xs font-medium uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('Included limits') }}</p>

                            <dl class="space-y-1.5 text-sm">
                                @foreach ($limitRows as $label => $limit)
                                    @if ($limit !== null)
                                        <div class="flex items-center justify-between gap-3">
                                            <dt class="text-slate-500 dark:text-slate-400">{{ $label }}</dt>
                                            <dd class="tabular-nums font-medium">{{ $limit }}</dd>
                                        </div>
                                    @endif
                                @endforeach
                            </dl>
                        </div>
                    @endif
                @endif
            </x-ui.card>
        @endif
    </div>
@endsection
