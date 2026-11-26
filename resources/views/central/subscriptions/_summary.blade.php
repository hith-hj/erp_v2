<x-ui.card class="border-t-4 border-primary" body-class="space-y-4" :title="__('Current subscription')"
                   :subtitle="__('Review the current plan, access status, and subscription term.')">
            @if ($subscription === null)
                <x-ui.alert type="warning">
                    {{ __('No subscription is assigned. Existing data remains readable, but provisioning requires a subscription.') }}
                </x-ui.alert>
            @else
                <dl class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('Plan') }}</dt>
                        <dd class="mt-1 text-base font-semibold">
                            {{ $plan?->name ?? __('a missing template') }}
                            @if ($plan !== null)
                                <span class="ms-2 break-all font-mono text-xs text-slate-500 dark:text-slate-400">{{ $plan->slug }}</span>
                            @endif
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('Status') }}</dt>
                        <dd class="mt-1">
                            <x-ui.badge :tone="$statusTone">{{ __($subscription->status->value) }}</x-ui.badge>

                            <x-ui.badge :tone="$subscription->allowsWrite() ? 'success' : 'danger'" class="ms-1">
                                {{ __($subscription->allowsWrite() ? 'writes allowed' : 'read-only') }}
                            </x-ui.badge>
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('Term') }}</dt>
                        <dd class="mt-1 text-sm">
                            {{ $subscription->starts_at?->translatedFormat('j F Y') ?? '—' }}
                            <span class="mx-1 text-slate-400">→</span>
                            {{ $subscription->ends_at?->translatedFormat('j F Y') ?? __('perpetual') }}
                        </dd>
                    </div>

                    <div>
                        <dt class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('Grace until') }}</dt>
                        <dd class="mt-1 text-sm">
                            {{ $subscription->grace_ends_at?->translatedFormat('j F Y') ?? '—' }}
                        </dd>
                    </div>

                    @if ($subscription->supersedes_id !== null)
                        <div class="sm:col-span-2 xl:col-span-4">
                            <dt class="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">{{ __('Supersedes') }}</dt>
                            <dd class="mt-1 font-mono text-xs text-slate-500 dark:text-slate-400">
                                {{ $subscription->supersedes_id }}
                            </dd>
                        </div>
                    @endif
                </dl>
            @endif
        </x-ui.card>
