@if ($subscription !== null)
        <div class="grid items-start gap-6 xl:grid-cols-3">
            <x-ui.card body-class="space-y-4" :title="__('Extend the term')"
                       :subtitle="__('Days added on top of the paid term. The binding itself is untouched.')">
                <form method="POST" action="{{ route('central.subscriptions.extend-time', $tenant) }}" class="space-y-3">
                    @csrf
                <input type="hidden" name="_subscription_section" value="adjustments">

                    <x-ui.input name="extra_days" type="number" min="1" max="3650" :label="__('Extra days')"
                                :value="old('extra_days', 30)" required />

                    <x-ui.input id="subscription-end-2" name="ends_at" type="date" :label="__('Or set a new end date')" :value="old('ends_at')" />

                    <x-ui.input id="extension-reason-1" name="reason" :label="__('Reason')" :value="old('reason')" />

                    <x-ui.button type="submit" variant="secondary" size="sm" class="w-full" icon="calendar-plus">{{ __('Extend time') }}</x-ui.button>
                </form>
            </x-ui.card>

            <x-ui.card body-class="space-y-4" :title="__('Grant a feature')"
                       :subtitle="__('A one-off grant on top of the plan, without rebinding the tenant.')">
                @if ($featureKeys === [])
                    <x-ui.alert type="info" class="mb-3">{{ __('Define a feature first — grants are validated against the catalogue.') }}</x-ui.alert>

                    <x-ui.button :href="route('central.features.create')" variant="secondary" size="sm" class="w-full">{{ __('Add a feature') }}</x-ui.button>
                @else
                    <form method="POST" action="{{ route('central.subscriptions.extend-feature', $tenant) }}" class="space-y-3">
                        @csrf
                <input type="hidden" name="_subscription_section" value="adjustments">

                        <x-ui.select name="feature_key" :label="__('Feature')" :options="$featureKeyOptions"
                                     :selected="old('feature_key')" required />

                        <x-ui.input id="subscription-end-3" name="ends_at" type="date" :label="__('Until')" :value="old('ends_at')"
                                    :hint="__('Blank = permanent grant.')" />

                        <x-ui.input id="extension-reason-2" name="reason" :label="__('Reason')" :value="old('reason')" />

                        <x-ui.button type="submit" variant="secondary" size="sm" class="w-full" icon="unlock">{{ __('Grant feature') }}</x-ui.button>
                    </form>
                @endif
            </x-ui.card>

            <x-ui.card body-class="space-y-4" :title="__('Raise a limit')"
                       :subtitle="__('Additive only. To lower a limit, use the override in the binding form.')">
                <form method="POST" action="{{ route('central.subscriptions.extend-limit', $tenant) }}" class="space-y-3">
                    @csrf
                <input type="hidden" name="_subscription_section" value="adjustments">

                    <x-ui.select name="limit_key" :label="__('Limit')" :options="$limitKeyOptions" :selected="old('limit_key')"
                                 required />

                    <x-ui.input name="delta" type="number" min="1" step="1" :label="__('Add how much')"
                                :value="old('delta', 1)" required />

                    <x-ui.input id="subscription-end-4" name="ends_at" type="date" :label="__('Until')" :value="old('ends_at')"
                                :hint="__('Blank = permanent.')" />

                    <x-ui.input id="extension-reason-3" name="reason" :label="__('Reason')" :value="old('reason')" />

                    <x-ui.button type="submit" variant="secondary" size="sm" class="w-full" icon="plus-lg">{{ __('Raise limit') }}</x-ui.button>
                </form>
            </x-ui.card>
        </div>

        <x-ui.card body-class="space-y-4" :title="__('Extensions recorded')"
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
                                'time' => __(':days extra days', ['days' => $extension->extra_days]),
                                'feature' => __('Grants :feature', ['feature' => $extension->feature_key]),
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
                                {{ $extension->ends_at?->toFormattedDateString() ?? __('permanent') }}
                            </x-ui.table.cell>
                            <x-ui.table.cell muted>{{ $extension->reason ?: '—' }}</x-ui.table.cell>
                        </x-ui.table.row>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.card>
        @endif
