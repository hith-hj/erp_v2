<x-ui.card body-class="space-y-4" :title="__($subscription === null ? 'Bind to a plan' : 'Change plan')"
                   :subtitle="__('Choose a plan, set its term, and adjust tenant-specific allowances.')">
            <form method="POST" action="{{ route('central.subscriptions.store', $tenant) }}" class="space-y-4"
                @if ($subscription !== null) data-confirm="{{ __('Apply this subscription? The selected plan, dates and overrides determine the workspace limits and features.') }}" @endif>
                @csrf
                <input type="hidden" name="_subscription_section" value="plan">

                <div class="grid gap-4 sm:grid-cols-3">
                    <x-ui.select name="plan_id" :label="__('Plan')" :options="$planOptions" :selected="old('plan_id', $plan?->id)"
                                 required />

                    <x-ui.input name="starts_at" type="date" :label="__('Starts')"
                                :value="old('starts_at', $subscription?->starts_at?->toDateString())" />

                    <x-ui.input id="subscription-end-1" name="ends_at" type="date" :label="__('Ends')"
                                :value="old('ends_at', $subscription?->ends_at?->toDateString())"
                                :hint="__('Blank means perpetual.')" />
                </div>

                @if ($limitKeys !== [])
                    <details @if ($oldLimits !== [] || $overrides !== []) open @endif class="rounded-lg border border-slate-200 p-4 dark:border-slate-700">
                        <summary class="cursor-pointer text-sm font-semibold">{{ __('Limit overrides') }}</summary>

                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
                            @foreach ($limitKeys as $limit)
                                <x-ui.input
                                    :name="'limits['.$limit->value.']'"
                                    :label="$limit->label()"
                                    type="number"
                                    min="0"
                                    step="1"
                                    :value="$oldLimits[$limit->value] ?? $overrides[$limit->value] ?? ''"
                                    :hint="__('Blank inherits the plan\'s value.')"
                                />
                            @endforeach
                        </div>
                    </details>
                @endif

                @if ($featureKeys !== [])
                    <details @if ($oldFeatures !== [] || $featureOverrides !== []) open @endif class="rounded-lg border border-slate-200 p-4 dark:border-slate-700">
                        <summary class="cursor-pointer text-sm font-semibold">{{ __('Feature overrides') }}</summary>

                        <div class="mt-4 grid gap-4 sm:grid-cols-2">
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
                    </details>
                @endif

                <x-ui.button type="submit" icon="check-lg">
                    {{ __($subscription === null ? 'Bind subscription' : 'Save subscription') }}
                </x-ui.button>

                @if ($subscription !== null)
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        {{ __('The previous subscription is kept in the subscription history.') }}
                    </p>
                @endif
            </form>
        </x-ui.card>
@if ($subscription !== null)
            <x-ui.card class="ring-red-200 dark:ring-red-900" body-class="space-y-4" :title="__('Cancel the subscription')"
                       :subtitle="__('Ends it now. The row is kept as billing history, and the tenant becomes read-only.')">
                <form method="POST" action="{{ route('central.subscriptions.cancel', $tenant) }}"
                      data-confirm="{{ __('Cancel this subscription? The tenant becomes read-only.') }}">
                    @csrf
                <input type="hidden" name="_subscription_section" value="plan">
                    <x-ui.button type="submit" variant="outline-danger" icon="x-circle">{{ __('Cancel subscription') }}</x-ui.button>
                </form>
            </x-ui.card>
        @endif
