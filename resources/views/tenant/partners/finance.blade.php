<x-ui.record-panel name="financial">
    <x-ui.card :title="__('Financial position')">
        <x-slot:header>
            <div class="flex items-center gap-1 text-xs text-slate-500 dark:text-slate-400">
                <span>{{ __('How to read balances') }}</span>
                <x-ui.help :label="__('How to read balances')">
                    <span class="block space-y-3">
                        <span class="block"><strong class="mb-1 block">{{ __('Balance scope') }}</strong>{{ __('Current balances across all dates. History filters do not change these balances. Roles and currencies are kept separate.') }}</span>
                        <span class="block"><strong class="mb-1 block">{{ __('Amounts owed and unallocated cash') }}</strong>{{ __('Amounts owed are shown separately without offsetting unpaid bills against credits or unallocated cash. Positive unallocated balance means we owe the partner; negative means the partner owes us.') }}</span>
                    </span>
                </x-ui.help>
            </div>
        </x-slot:header>
        @include('tenant.partners.summary', ['summary' => $partnerFinance['summary'], 'compact' => false])
    </x-ui.card>
</x-ui.record-panel>
<x-ui.record-panel name="partner-ledger">
    <div class="flex flex-wrap gap-2">@include('tenant.partners.cash-actions', ['partnerId' => $record->id])</div>
    <x-ui.help :text="__('Partner cash entries remain unallocated. They do not settle a trade document.')" />
    @include('tenant.partners.history-filters', ['section' => 'partner-ledger'])
    <x-ui.table>
        <x-slot:head><tr>
            @foreach(['Date / type', 'Partner role', 'Partner amount', 'Cash amount', 'Accepted rate', 'Reason', 'Actions'] as $label)<x-ui.table.heading>{{ __($label) }}</x-ui.table.heading>@endforeach
        </tr></x-slot:head>
        @forelse($partnerFinance['cash'] as $entry)
            <x-ui.table.row>
                <x-ui.table.cell>{{ workspace_datetime($entry->created_at) }}<div>{{ __(ucfirst($entry->kind)) }}</div><div class="text-xs">{{ $entry->id }}</div>@if($entry->reverses_id)<div>{{ __('Reverses') }} {{ $entry->reverses_id }}</div>@endif</x-ui.table.cell>
                <x-ui.table.cell>{{ __(ucfirst($entry->role)) }}</x-ui.table.cell>
                <x-ui.table.cell>{{ display_money($entry->amount) }} {{ $entry->currency_code }}</x-ui.table.cell>
                <x-ui.table.cell>{{ display_money($entry->cashPosting->amount) }} {{ $entry->cashPosting->currency_code }}<div>{{ $entry->cashPosting->cashier->name }}</div></x-ui.table.cell>
                <x-ui.table.cell><span dir="ltr">{{ $entry->accepted_rate }}</span>@if($entry->overridden)<div>{{ __('Override') }}</div>@endif</x-ui.table.cell>
                <x-ui.table.cell>{{ $entry->reason }}@if($entry->reversal)<div>{{ __('Reversed') }} · {{ $entry->reversal->id }}</div>@endif</x-ui.table.cell>
                <x-ui.table.cell>
                    @if($entry->kind !== 'reversal' && ! $entry->reversal && tenant_can('partner-finance.reverse') && tenant_can('cash-postings.reverse'))
                        <form method="POST" action="{{ route('tenant.partner-cash.reverse', $entry->id) }}" class="space-y-2" data-confirm="{{ __('Reverse this partner cash entry?') }}">
                            @csrf
                            <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::ulid() }}">
                            <x-ui.input name="reason" :id="'reverse-reason-'.$entry->id" :label="__('Reason')" maxlength="500" required />
                            <x-ui.button type="submit" variant="danger">{{ __('Reverse') }}</x-ui.button>
                        </form>
                    @endif
                </x-ui.table.cell>
            </x-ui.table.row>
        @empty<x-ui.table.row><x-ui.table.cell colspan="7">{{ __('No partner cash entries found.') }}</x-ui.table.cell></x-ui.table.row>@endforelse
    </x-ui.table>
    <x-ui.table.pagination :paginator="$partnerFinance['cash']" />
</x-ui.record-panel>
@if($partnerFinance['documents'] !== null)
<x-ui.record-panel name="documents">
    @include('tenant.partners.history-filters', ['section' => 'documents'])
    <x-ui.table>
        <x-slot:head><tr>@foreach(['Date / type', 'Reference', 'Status', 'Total', 'Outstanding'] as $label)<x-ui.table.heading>{{ __($label) }}</x-ui.table.heading>@endforeach</tr></x-slot:head>
        @forelse($partnerFinance['documents'] as $document)
            <x-ui.table.row>
                <x-ui.table.cell>{{ workspace_datetime($document->created_at) }}<div>{{ __(ucfirst($document->kind)) }}</div></x-ui.table.cell>
                <x-ui.table.cell><a class="text-primary hover:underline" href="{{ route('tenant.documents.show', $document->id) }}">{{ $document->reference ?: $document->id }}</a></x-ui.table.cell>
                <x-ui.table.cell>{{ __(ucfirst($document->status)) }}</x-ui.table.cell>
                <x-ui.table.cell>{{ display_money($document->total) }} {{ $document->currency_code }}</x-ui.table.cell>
                <x-ui.table.cell>{{ $document->bill ? display_money($document->bill->outstanding).' '.$document->currency_code : '—' }}</x-ui.table.cell>
            </x-ui.table.row>
        @empty<x-ui.table.row><x-ui.table.cell colspan="5">{{ __('No documents found.') }}</x-ui.table.cell></x-ui.table.row>@endforelse
    </x-ui.table>
    <x-ui.table.pagination :paginator="$partnerFinance['documents']" />
</x-ui.record-panel>
<x-ui.record-panel name="payments">
    @include('tenant.partners.history-filters', ['section' => 'payments'])
    <x-ui.card :title="__('Payments and refunds')">
        <x-ui.table><x-slot:head><tr>@foreach(['Date / type', 'Trade document', 'Partner amount', 'Cash amount', 'Accepted rate', 'Status'] as $label)<x-ui.table.heading>{{ __($label) }}</x-ui.table.heading>@endforeach</tr></x-slot:head>
            @forelse($partnerFinance['payments'] as $payment)
                <x-ui.table.row>
                    <x-ui.table.cell>{{ workspace_datetime($payment->created_at) }}<div>{{ __(ucfirst($payment->kind)) }}</div><div class="text-xs">{{ $payment->id }}</div><div>{{ $payment->cashPosting->reason }}</div></x-ui.table.cell>
                    <x-ui.table.cell><a class="text-primary hover:underline" href="{{ route('tenant.documents.show', $payment->bill->trade_document_id) }}">{{ $payment->bill->document->reference ?: $payment->bill->trade_document_id }}</a></x-ui.table.cell>
                    <x-ui.table.cell>{{ display_money($payment->bill_amount) }} {{ $payment->bill->document->currency_code }}</x-ui.table.cell>
                    <x-ui.table.cell>{{ display_money($payment->cashier_amount) }} {{ $payment->cashPosting->currency_code }}<div>{{ $payment->cashPosting->cashier->name }}</div></x-ui.table.cell>
                    <x-ui.table.cell><span dir="ltr">{{ $payment->accepted_rate }}</span></x-ui.table.cell>
                    <x-ui.table.cell>{{ $payment->reversal ? __('Reversed') : __('Posted') }}@if($payment->reversal)<div>{{ workspace_datetime($payment->reversal->created_at) }} · {{ $payment->reversal->id }}</div>@endif</x-ui.table.cell>
                </x-ui.table.row>
            @empty<x-ui.table.row><x-ui.table.cell colspan="6">{{ __('No payments found.') }}</x-ui.table.cell></x-ui.table.row>@endforelse
        </x-ui.table>
        <x-ui.table.pagination :paginator="$partnerFinance['payments']" />
    </x-ui.card>
    <x-ui.card :title="__('Returns')">
        <x-ui.table><x-slot:head><tr>@foreach(['Date / type', 'Trade document', 'Amount', 'Original return credit', 'Reason'] as $label)<x-ui.table.heading>{{ __($label) }}</x-ui.table.heading>@endforeach</tr></x-slot:head>
            @forelse($partnerFinance['returns'] as $return)
                <x-ui.table.row>
                    <x-ui.table.cell>{{ workspace_datetime($return->created_at) }}<div>{{ __(ucfirst($return->mode)) }}</div></x-ui.table.cell>
                    <x-ui.table.cell><a class="text-primary hover:underline" href="{{ route('tenant.documents.show', $return->trade_document_id) }}">{{ $return->document->reference ?: $return->trade_document_id }}</a></x-ui.table.cell>
                    <x-ui.table.cell>{{ display_money($return->amount) }} {{ $return->document->currency_code }}</x-ui.table.cell>
                    <x-ui.table.cell>{{ display_money($return->credit_amount) }} {{ $return->document->currency_code }}</x-ui.table.cell>
                    <x-ui.table.cell>{{ $return->reason }}</x-ui.table.cell>
                </x-ui.table.row>
            @empty<x-ui.table.row><x-ui.table.cell colspan="5">{{ __('No returns found.') }}</x-ui.table.cell></x-ui.table.row>@endforelse
        </x-ui.table>
        <x-ui.table.pagination :paginator="$partnerFinance['returns']" />
    </x-ui.card>
    <x-ui.card :title="__('Applied return credits')">
        <x-ui.table><x-slot:head><tr>@foreach(['Date', 'Source document', 'Trade document', 'Amount', 'Reason'] as $label)<x-ui.table.heading>{{ __($label) }}</x-ui.table.heading>@endforeach</tr></x-slot:head>
            @forelse($partnerFinance['credits'] as $credit)
                <x-ui.table.row>
                    <x-ui.table.cell>{{ workspace_datetime($credit->created_at) }}</x-ui.table.cell>
                    <x-ui.table.cell><a class="text-primary hover:underline" href="{{ route('tenant.documents.show', $credit->sourceReturn->trade_document_id) }}">{{ $credit->sourceReturn->document->reference ?: $credit->sourceReturn->trade_document_id }}</a></x-ui.table.cell>
                    <x-ui.table.cell><a class="text-primary hover:underline" href="{{ route('tenant.documents.show', $credit->bill->trade_document_id) }}">{{ $credit->bill->document->reference ?: $credit->bill->trade_document_id }}</a></x-ui.table.cell>
                    <x-ui.table.cell>{{ display_money($credit->amount) }} {{ $credit->bill->document->currency_code }}</x-ui.table.cell>
                    <x-ui.table.cell>{{ $credit->reason }}</x-ui.table.cell>
                </x-ui.table.row>
            @empty<x-ui.table.row><x-ui.table.cell colspan="5">{{ __('No credit applications found.') }}</x-ui.table.cell></x-ui.table.row>@endforelse
        </x-ui.table>
        <x-ui.table.pagination :paginator="$partnerFinance['credits']" />
    </x-ui.card>
</x-ui.record-panel>
@endif
