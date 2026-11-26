@extends('layouts.tenant')

@section('heading', __('Settings'))
@section('subtitle', __('Manage preferences for everyone in this workspace.'))

@section('content')
    @php
        $canUpdate = tenant_can('settings.update');
        $precisionOptions = range(0, \App\Support\MoneyDisplay::MAX_PLACES);
        $moneyExamples = array_map(fn (int $places) => \App\Support\DecimalDisplay::format('1234.56789123', $places), $precisionOptions);
    @endphp

    <div class="mx-auto max-w-5xl space-y-5">
        <x-ui.card :title="__('Theme')">
            <fieldset class="flex flex-wrap items-center gap-2">
                <legend class="sr-only">{{ __('Theme') }}</legend>
                <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700">
                    <input type="radio" name="appearance_theme" value="light" x-bind:checked="!dark" x-on:change="setTheme('light')" class="accent-primary">
                    <x-ui.icon name="sun" />{{ __('Light theme') }}
                </label>
                <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 text-sm dark:border-slate-700">
                    <input type="radio" name="appearance_theme" value="dark" x-bind:checked="dark" x-on:change="setTheme('dark')" class="accent-primary">
                    <x-ui.icon name="moon-stars" />{{ __('Dark theme') }}
                </label>
                <p class="text-xs text-slate-500 dark:text-slate-400">{{ __('Theme changes are saved automatically in this browser.') }}</p>
            </fieldset>
        </x-ui.card>
        <x-ui.card :title="__('Regional settings')">
            <p class="mb-4 text-sm text-slate-600 dark:text-slate-400">{{ __('Set the default language for new sessions and the timezone used for timestamps and report dates.') }}</p>
            @if ($canUpdate)
                <form method="POST" action="{{ route('tenant.settings.regional.update') }}" class="space-y-4">
                    @csrf @method('PUT')
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.select name="default_locale" :label="__('Default language')" :value="$defaultLocale"
                            :options="['en' => 'English', 'ar' => 'العربية']" />
                        <x-ui.select name="timezone" :label="__('Workspace timezone')" :value="$workspaceTimezone"
                            :options="array_combine(timezone_identifiers_list(), timezone_identifiers_list())" />
                    </div>
                    <div class="flex justify-end">
                        <x-ui.button type="submit" icon="check-lg">{{ __('Save regional settings') }}</x-ui.button>
                    </div>
                </form>
            @else
                <dl class="grid gap-4 text-sm sm:grid-cols-2">
                    <div><dt>{{ __('Default language') }}</dt><dd class="font-semibold">{{ $defaultLocale === 'ar' ? 'العربية' : 'English' }}</dd></div>
                    <div><dt>{{ __('Workspace timezone') }}</dt><dd class="font-semibold" dir="ltr">{{ $workspaceTimezone }}</dd></div>
                </dl>
            @endif
        </x-ui.card>

        <x-ui.card>
            <div class="space-y-5" x-data="{ places: @js(old('money_decimal_places', $moneyDecimalPlaces)), examples: @js($moneyExamples) }">
            <div class="flex items-start gap-3">
                <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-primary/10 text-accent"><x-ui.icon name="cash-stack" /></span>
                <div>
                    <h2 class="text-base font-semibold">{{ __('Money display') }}</h2>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ __('Choose how money amounts appear across the workspace. Calculations keep their full precision.') }}</p>
                </div>
            </div>

                @if ($canUpdate)
                    <form method="POST" action="{{ route('tenant.settings.money.update') }}">
                    @csrf @method('PUT')
                @endif
                <div class="grid gap-4 rounded-xl border border-slate-200 p-4 dark:border-slate-800 sm:grid-cols-2 sm:items-center">
                    @if ($canUpdate)
                        <x-ui.select name="money_decimal_places" :label="__('Money decimal places')"
                            :options="$precisionOptions" :value="$moneyDecimalPlaces" x-model="places" />
                    @else
                        <dl>
                            <dt class="text-xs font-medium text-slate-600 dark:text-slate-400">{{ __('Money decimal places') }}</dt>
                            <dd class="mt-1 text-sm font-semibold">{{ $moneyDecimalPlaces }}</dd>
                        </dl>
                    @endif
                    <div class="min-w-0 rounded-lg bg-slate-50 px-4 py-3 dark:bg-slate-800/70">
                        <p class="text-xs font-medium text-slate-600 dark:text-slate-400">{{ __('Amount preview') }}</p>
                        <output for="{{ $canUpdate ? 'money_decimal_places' : '' }}" class="mt-1 block break-all font-mono text-lg font-semibold tabular-nums" dir="ltr"
                            x-text="examples[places] ?? examples[@js($moneyDecimalPlaces)]">{{ $moneyExamples[$moneyDecimalPlaces] }}</output>
                    </div>
                </div>
                @if ($canUpdate)
                    <div class="mt-4 flex justify-end">
                        <x-ui.button type="submit" icon="check-lg">{{ __('Save money display') }}</x-ui.button>
                    </div>
                    </form>
                @endif
            </div>
        </x-ui.card>

        <x-ui.card>
            <div class="space-y-5" x-data="{ color: @js($primaryColor) }">
            <div class="flex items-start gap-3">
                <span class="grid size-10 shrink-0 place-items-center rounded-lg bg-primary/10 text-accent"><x-ui.icon name="palette" /></span>
                <div>
                    <h2 class="text-base font-semibold">{{ __('Appearance') }}</h2>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">{{ __('The primary colour drives the navigation, buttons and highlights of this workspace.') }}</p>
                </div>
            </div>

                @if ($canUpdate)
                    <form method="POST" action="{{ route('tenant.settings.update') }}">
                    @csrf @method('PUT')
                @endif
                <div class="grid gap-4 rounded-xl border border-slate-200 p-4 dark:border-slate-800 sm:grid-cols-2 sm:items-center">
                    @if ($canUpdate)
                        <x-ui.input name="primary_color" type="color" :label="__('Primary colour')"
                            :value="$primaryColor" class="h-11 w-24 cursor-pointer" x-model="color" />
                    @else
                        <dl>
                            <dt class="text-xs font-medium text-slate-600 dark:text-slate-400">{{ __('Primary colour') }}</dt>
                            <dd class="mt-1 font-mono text-sm font-semibold">{{ strtoupper($primaryColor) }}</dd>
                        </dl>
                    @endif
                    <div class="rounded-lg bg-slate-50 px-4 py-3 dark:bg-slate-800/70">
                        <p class="text-xs font-medium text-slate-600 dark:text-slate-400">{{ __('Colour preview') }}</p>
                        <div class="mt-2 flex items-center gap-3">
                            <span aria-hidden="true" class="size-7 rounded-md ring-1 ring-black/10 dark:ring-white/20"
                                style="background-color: {{ $primaryColor }}" x-bind:style="{ backgroundColor: color }"></span>
                            <output for="{{ $canUpdate ? 'primary_color' : '' }}" class="font-mono text-sm font-semibold" dir="ltr"
                                x-text="color.toUpperCase()">{{ strtoupper($primaryColor) }}</output>
                        </div>
                    </div>
                </div>
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="text-xs text-slate-500 dark:text-slate-400">{{ __('Theme, direction and side-nav style are saved per device in this browser.') }}</p>
                    @if ($canUpdate)
                        <x-ui.button type="submit" icon="check-lg" class="ms-auto">{{ __('Save appearance') }}</x-ui.button>
                    @endif
                </div>
                @if ($canUpdate)
                    </form>
                @endif
            </div>
        </x-ui.card>
    </div>
@endsection
