@if ($chartGroups)
<section class="space-y-4" aria-label="{{ __('Balance charts') }}">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="flex items-center gap-2 text-base font-semibold">{{ __('Balance charts') }}
            <x-ui.help :label="__('Balance charts')" :text="__('Charts reflect the displayed rows and filters. Each currency has its own scale.')" />
        </h2>
    </div>
    <div class="grid items-start gap-4 xl:grid-cols-2">
    @foreach ($chartGroups as $group)
        <x-ui.card :title="$group['currency']">
            <div class="mb-4 flex flex-wrap gap-x-6 gap-y-2 border-b border-slate-200 pb-3 text-sm dark:border-slate-700">
                @if ($kind === 'capital')
                    <div><span class="text-slate-500 dark:text-slate-400">{{ __('Net contributed capital') }}</span><strong class="ms-2 tabular-nums" dir="ltr">{{ display_money($group['balance']) }} {{ $group['currency'] }}</strong></div>
                    <x-ui.help :label="__('Net contributed capital')" :text="__('Negative balances extend below zero.')" />
                @else
                    <div><span class="inline-block size-2.5 rounded-sm bg-teal-600" aria-hidden="true"></span> {{ __('Partner owes us') }} <strong class="ms-2 tabular-nums" dir="ltr">{{ display_money($group['owed_to_us']) }}</strong></div>
                    <div><span class="inline-block size-2.5 rounded-sm bg-amber-600" aria-hidden="true"></span> {{ __('We owe partner') }} <strong class="ms-2 tabular-nums" dir="ltr">{{ display_money($group['we_owe']) }}</strong></div>
                @endif
            </div>
            <div class="flex gap-3" dir="ltr">
                <div class="relative h-64 w-20 shrink-0 text-end text-xs tabular-nums text-slate-500 dark:text-slate-400" aria-hidden="true">
                    <span class="absolute end-0 top-0">{{ display_money($group['maximum']) }}</span>
                    <span class="absolute end-0 {{ $kind === 'capital' ? 'top-1/2 -translate-y-1/2' : 'bottom-0' }}">0</span>
                    @if ($kind === 'capital')<span class="absolute bottom-0 end-0">−{{ display_money($group['maximum']) }}</span>@endif
                </div>
                <div class="min-w-0 flex-1 overflow-x-auto pb-2">
                    <div class="flex min-w-full gap-4 px-3" style="width: max-content;">
                    @foreach ($group['rows'] as $chartRow)
                        <div class="w-32 shrink-0">
                            <div class="relative h-64 border-b border-slate-300 dark:border-slate-600">
                                @foreach ([0, 25, 50, 75, 100] as $tick)<span class="absolute inset-x-0 border-t border-slate-200 dark:border-slate-700" style="bottom: {{ $tick }}%;" aria-hidden="true"></span>@endforeach
                                @if ($kind === 'capital')
                                    <span class="absolute inset-x-0 top-1/2 z-10 border-t border-slate-400" aria-hidden="true"></span>
                                    <div class="absolute left-1/2 w-10 -translate-x-1/2 rounded-sm {{ $chartRow['negative'] ? 'bg-rose-600' : 'bg-teal-600' }} print:border" style="height: {{ $chartRow['balance_width'] }}%; {{ $chartRow['negative'] ? 'top' : 'bottom' }}: 50%;" role="img" aria-label="{{ $chartRow['name'].' · '.__('Net contributed capital').': '.$chartRow['balance'].' '.$group['currency'] }}" title="{{ $chartRow['balance'].' '.$group['currency'] }}"></div>
                                @else
                                    @foreach (['owed_to_us' => ['Partner owes us', 'bg-teal-600', '20%'], 'we_owe' => ['We owe partner', 'bg-amber-600', '55%']] as $field => [$label, $color, $position])
                                        <div class="absolute bottom-0 w-8 rounded-t {{ $color }} print:border" style="height: {{ $chartRow[$field.'_width'] }}%; left: {{ $position }};" role="img" aria-label="{{ $chartRow['name'].' · '.__($label).': '.$chartRow[$field].' '.$group['currency'] }}" title="{{ __($label).': '.$chartRow[$field].' '.$group['currency'] }}"></div>
                                    @endforeach
                                @endif
                            </div>
                            <div class="mt-2 space-y-1 text-center text-xs" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
                                <p class="break-words font-medium">{{ $chartRow['name'] }}</p>
                                @if ($kind === 'capital')
                                    <p class="break-all tabular-nums" dir="ltr">{{ display_money($chartRow['balance']) }}</p>
                                @else
                                    <p class="break-all tabular-nums text-teal-700 dark:text-teal-300" dir="ltr">{{ display_money($chartRow['owed_to_us']) }}</p>
                                    <p class="break-all tabular-nums text-amber-700 dark:text-amber-300" dir="ltr">{{ display_money($chartRow['we_owe']) }}</p>
                                @endif
                            </div>
                        </div>
                    @endforeach
                    </div>
                </div>
            </div>
        </x-ui.card>
    @endforeach
    </div>
</section>
@endif
