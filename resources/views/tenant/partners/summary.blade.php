@forelse($summary as $role => $currencies)
    @foreach($currencies as $item)
        <div class="space-y-1 border-b border-slate-100 py-3 text-sm dark:border-slate-800">
            <div class="font-semibold">{{ __(ucfirst($role)) }} · {{ $item['currency'] }}</div>
            <div>{{ __('Partner owes us') }}: <span dir="ltr">{{ display_decimal($item['partner_owes']) }}</span></div>
            <div>{{ __('We owe partner') }}: <span dir="ltr">{{ display_decimal($item['we_owe']) }}</span></div>
            @unless($compact ?? false)
                <dl class="grid gap-2 sm:grid-cols-2">
                    @foreach(['trade_total' => 'Posted trade total', 'outstanding' => 'Unpaid trade documents', 'return_credit' => 'Retained return credits', 'received' => 'Unallocated partner receipts', 'paid' => 'Unallocated partner payments', 'unallocated' => 'Unallocated balance'] as $field => $label)
                        <div><dt class="text-slate-500">{{ __($label) }}</dt><dd dir="ltr">{{ display_decimal($item[$field]) }} {{ $item['currency'] }}</dd></div>
                    @endforeach
                </dl>
            @endunless
        </div>
    @endforeach
@empty
    <p class="text-sm text-slate-500">{{ __('No partner financial activity.') }}</p>
@endforelse
