@extends('layouts.tenant')
@php
    $postingMessage = __('Posting this invoice updates inventory and creates a payable or receivable for the partner.');
    $oldReturnLines = collect(old('lines', []))->keyBy('line_id');
    $returnPreviewLines = $lines->map(fn ($line) => $line->only(['id', 'quantity', 'unit_price', 'total', 'returned_quantity', 'returned_amount'])
        + ['input' => $oldReturnLines->get($line->id)['quantity'] ?? '']);
@endphp
@section('heading', $document->reference ?: __('Trade document'))
@section('subtitle', ($document->kind === 'purchase' ? __('Purchase') : __('Sale')).' · '.($document->status === 'saved' ? __('Posted') : __(ucfirst($document->status))))
@section('actions')
<div class="flex flex-wrap items-center gap-3 print:hidden">
<x-ui.button variant="ghost" :href="route('tenant.documents.index')">{{ __('Purchases and sales') }}</x-ui.button>
@if(tenant_can('documents.'.$document->kind.'.export'))
<x-ui.button variant="secondary" type="button" onclick="window.print()">{{ __('Print') }}</x-ui.button>
@endif
@if($document->status === 'draft' && tenant_can('documents.'.$document->kind.'.update'))<x-ui.button variant="secondary" :href="route('tenant.documents.edit', $document->id)">{{ __('Edit draft') }}</x-ui.button>
@endif
@foreach(['save' => 'draft', 'check' => 'saved', 'audit' => 'checked', 'delete' => 'draft'] as $operation => $required)
@if($document->status === $required && tenant_can('documents.'.$document->kind.'.'.$operation))<form method="POST" action="{{ route('tenant.documents.'.($operation === 'delete' ? 'destroy' : $operation), $document->id) }}" class="inline-block" @if($operation === 'save') data-confirm="{{ $postingMessage }}" @endif>
@csrf @if($operation === 'delete') @method('DELETE') @endif<input type="hidden" name="version" value="{{ $document->version }}"><x-ui.button type="submit" :variant="$operation === 'delete' ? 'ghost' : 'primary'">{{ __(['save' => 'Post invoice', 'check' => 'Check document', 'audit' => 'Audit document', 'delete' => 'Delete draft'][$operation]) }}</x-ui.button></form>
@endif
@endforeach
</div>
@endsection
@section('content')
@if ($document->status === 'draft')
    <x-ui.alert type="info" class="mb-4">
        {{ __('This invoice is a draft.') }}
        @if(tenant_can('documents.'.$document->kind.'.save')){{ $postingMessage }}@endif
    </x-ui.alert>
@endif
@if ($document->requires_pricing)<p role="status" class="mb-4 rounded-lg border border-amber-300 p-3 text-amber-700 dark:text-amber-300">{{ __('Price this customer request before posting it.') }}</p>@endif
<div class="space-y-3">

<x-ui.record-tabs :sections="['details' => ['Record details', 'receipt'], 'payments' => ['Payments and refunds', 'wallet2'], 'returns' => ['Returns and partner credits', 'arrow-return-left'], 'credits' => ['Credit applications', 'journal-bookmark']]">
<x-ui.record-panel name="details">
<section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900 sm:p-6">
    <p class="break-all text-xs text-slate-500">{{ __('Reference') }}: {{ $document->id }}</p>
    <p class="mt-3 text-sm">{{ __('Invoice source') }}: <strong>{{ \App\Support\InvoiceSources::labels()[$document->source] ?? __('Unknown source') }}</strong></p>
    @if($customerRequestId && tenant_can('customer-orders.review'))<a class="text-primary underline" href="{{ route('tenant.customer-orders.show', $customerRequestId) }}">{{ __('Customer request') }}</a>@endif
    <dl class="mt-3 grid grid-cols-2 gap-3 border-t border-slate-100 pt-3 dark:border-slate-800 sm:grid-cols-3">
        <div><dt class="text-xs text-slate-500">{{ __('Partner') }}</dt><dd class="mt-1 font-medium">@if(tenant_can('partners.view') && !$partner->trashed())<a href="{{ route('tenant.partners.show', $partner->id) }}" target="_blank" rel="noopener noreferrer" class="text-accent underline decoration-dotted underline-offset-4 hover:decoration-solid">{{ $partner->name }}</a>@else{{ $partner->name }}@endif</dd></div>
        <div><dt class="text-xs text-slate-500">{{ __('Inventory') }}</dt><dd class="mt-1 font-medium">@if(tenant_can('inventories.browse') && !$inventory->trashed())<a href="{{ route('tenant.inventories.show', $inventory->id) }}" target="_blank" rel="noopener noreferrer" class="text-accent underline decoration-dotted underline-offset-4 hover:decoration-solid">{{ $inventory->name }}</a>@else{{ $inventory->name }}@endif</dd></div>
        <div><dt class="text-xs text-slate-500">{{ __('Currency') }}</dt><dd class="mt-1 font-medium">{{ $document->currency_code }}</dd></div>
    </dl>
    <div class="mt-3 grid grid-cols-2 gap-2">
        <div class="min-w-0 rounded-lg bg-slate-50 p-2 dark:bg-slate-800"><p class="text-xs text-slate-600 dark:text-slate-300">{{ __('Total') }}</p><p class="mt-1 wrap-anywhere font-semibold tabular-nums sm:text-lg"><bdi>{{ display_money($document->total) }} <span class="text-sm font-normal">{{ $document->currency_code }}</span></bdi></p></div>
        <div class="min-w-0 rounded-lg bg-primary/5 p-2 ring-1 ring-inset ring-primary/15"><p class="text-xs text-slate-600 dark:text-slate-300">{{ __('Outstanding') }}</p><p class="mt-1 wrap-anywhere font-semibold tabular-nums sm:text-lg"><bdi>{{ display_money($bill?->outstanding ?? '—') }} <span class="text-sm font-normal">{{ $document->currency_code }}</span></bdi></p></div>
    </div>
    @if($document->note)<p class="mt-4 whitespace-pre-line text-sm text-slate-600 dark:text-slate-300">{{ $document->note }}</p>@endif
    <details class="mt-4 text-xs text-slate-500"><summary class="cursor-pointer">{{ __('Additional details') }}</summary><p class="mt-2">{{ __('Mark') }}: {{ $document->mark }} · {{ __('Level') }}: {{ $document->level }} · {{ __('Recorded discount (informational)') }}: {{ display_decimal($document->recorded_discount) }}</p></details>
</section>

<h2 class="text-base font-semibold">{{ __('Materials') }}</h2>
<x-ui.table stacked :label="__('Materials')"><x-slot:head><tr role="row"><x-ui.table.heading>{{ __('Material') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Quantity') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Unit price') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Total') }}</x-ui.table.heading></tr></x-slot:head>
@foreach($lines as $line)<x-ui.table.row><x-ui.table.cell mobile-wide>{{ $line->name }}</x-ui.table.cell><x-ui.table.cell :mobile-label="__('Quantity')"><bdi>{{ display_decimal($line->quantity) }} {{ $line->unit_code }}</bdi></x-ui.table.cell><x-ui.table.cell :mobile-label="__('Unit price')"><bdi>{{ display_money($line->unit_price) }}</bdi></x-ui.table.cell><x-ui.table.cell :mobile-label="__('Total')"><bdi>{{ display_money($line->total) }}</bdi></x-ui.table.cell></x-ui.table.row>
@endforeach</x-ui.table>

@php($returnedLines = $lines->filter(fn ($line) => \Brick\Math\BigDecimal::of($line->returned_quantity)->isGreaterThan(0)))
@if($returnedLines->isNotEmpty())
<section class="space-y-3" aria-labelledby="returned-materials-heading">
<h2 id="returned-materials-heading" class="text-base font-semibold">{{ __('Returned materials') }}</h2>
<x-ui.table stacked :label="__('Returned materials')"><x-slot:head><tr role="row"><x-ui.table.heading>{{ __('Material') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Original quantity') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Returned quantity') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Remaining quantity') }}</x-ui.table.heading></tr></x-slot:head>
@foreach($returnedLines as $line)<x-ui.table.row><x-ui.table.cell mobile-wide>{{ $line->name }}</x-ui.table.cell><x-ui.table.cell :mobile-label="__('Original quantity')"><bdi>{{ display_decimal($line->quantity) }} {{ $line->unit_code }}</bdi></x-ui.table.cell><x-ui.table.cell :mobile-label="__('Returned quantity')"><bdi>{{ display_decimal($line->returned_quantity) }} {{ $line->unit_code }}</bdi></x-ui.table.cell><x-ui.table.cell :mobile-label="__('Remaining quantity')"><bdi>{{ display_decimal($line->remaining_quantity) }} {{ $line->unit_code }}</bdi></x-ui.table.cell></x-ui.table.row>
@endforeach</x-ui.table>
</section>
@endif

</x-ui.record-panel>
<x-ui.record-panel name="payments">
@if($bill && tenant_can('documents.'.$document->kind.'.pay'))
<x-ui.document-section :open="true" :title="__('Record payment')" :description="__('Choose a cashier and enter the amount received or paid.')" class="print:hidden">
<p class="mb-3 text-sm">{{ __('Outstanding') }} <strong dir="ltr">{{ display_money($bill->outstanding) }} {{ $document->currency_code }}</strong></p>
<form method="POST" action="{{ route('tenant.documents.pay', $document->id) }}" class="grid items-end gap-4 md:grid-cols-2 xl:grid-cols-3"
    x-data="tradePayment(@js($bill->outstanding), @js($cashierRates), @js(old('cashier_id', $cashiers->keys()->first())), @js(old('rate', '')), @js(\App\Support\MoneyDisplay::precision()), @js($document->currency_code), @js(old('amount', '')))">
@csrf
<input type="hidden" name="request_key" value="{{ old('request_key', (string) Illuminate\Support\Str::ulid()) }}">
<x-ui.select id="document-action-2-cashier_id" name="cashier_id" :label="__('Cashier')" :options="$cashiers" x-model="cashierId"/>
<x-ui.input id="payment-cashier-outstanding" :label="__('Outstanding in cashier currency')" value="—" x-bind:value="cashierOutstanding" readonly dir="ltr"/>
<x-ui.input id="document-action-2-amount" name="amount" :label="__('Amount in cashier currency')" :value="old('amount')" x-model="amount" inputmode="decimal" required/>
<x-ui.input id="document-action-2-rate" name="rate" :label="__('Optional exchange rate override')" :value="old('rate')" x-model="rateOverride" inputmode="decimal" :hint="__('Bill currency units per one cashier currency unit. Leave blank to use the current configured rate.')"/>
<x-ui.input id="document-action-2-reason" name="reason" :label="__('Reason')" :value="old('reason')" required/>
<x-ui.settlement-preview class="col-span-full" remaining-label="Outstanding after payment" />
<x-ui.button type="submit">{{ __('Pay bill') }}</x-ui.button></form>
</x-ui.document-section>
@endif
<x-ui.document-section :title="__('Payments and refunds')" :open="true">
@foreach($settlements as $payment)
<p dir="ltr">{{ $payment->kind }} · {{ display_money($payment->cashier_amount) }} × {{ display_decimal($payment->accepted_rate) }} = {{ display_money($payment->bill_amount) }} {{ $document->currency_code }}</p>
@if(isset($reversed[$payment->id]))
<p>{{ __('Reversed') }}: {{ $reversed[$payment->id] }}</p>
@endif
@if(tenant_can('documents.'.$document->kind.'.correct') && !isset($reversed[$payment->id]))
<details class="my-3 rounded-lg border border-slate-200 p-3 dark:border-slate-700 print:hidden"><summary class="cursor-pointer text-xs font-medium text-red-600">{{ __('Reverse settlement') }}</summary><form method="POST" action="{{ route('tenant.documents.correct', $document->id) }}" class="mt-3 flex flex-wrap items-end gap-3">
@csrf<input type="hidden" name="settlement_id" value="{{ $payment->id }}"><input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::ulid() }}"><x-ui.input id="document-action-4-reason" name="reason" :label="__('Reason')" required/><x-ui.button type="submit">{{ __('Reverse settlement') }}</x-ui.button></form></details>
@endif

@endforeach
@if($settlements->isEmpty())<p class="text-sm text-slate-500">{{ __('No payments or refunds yet.') }}</p>@endif
{{ $settlements->links() }}
</x-ui.document-section>

</x-ui.record-panel>
<x-ui.record-panel name="returns">
@if($bill && tenant_can('documents.'.$document->kind.'.return'))
<x-ui.document-section :open="true" :title="__('Return materials')" :description="__('Returns first reduce the outstanding bill. Only amounts already paid can become partner credit or a cash refund.')" class="print:hidden">
<form method="POST" action="{{ route('tenant.documents.return', $document->id) }}" class="space-y-2"
    x-data="tradePayment(@js($bill->outstanding), @js($cashierRates), @js(old('refund.cashier_id', $cashiers->keys()->first())), @js(old('refund.rate', '')), @js(\App\Support\MoneyDisplay::precision()), @js($document->currency_code), @js(old('refund.amount', '')), @js($returnPreviewLines), @js(old('mode', 'credit')))">
    @csrf
    <input type="hidden" name="request_key" value="{{ old('request_key', (string) Illuminate\Support\Str::ulid()) }}">
    @error('lines')<p role="alert" class="text-sm text-red-600">{{ $message }}</p>@enderror
    <table class="w-full text-start text-sm">
        <thead class="border-b border-slate-200 text-xs text-slate-600 dark:border-slate-800 dark:text-slate-400">
            <tr>
                <th scope="col" class="pb-1 text-start font-medium">{{ __('Material') }}</th>
                <th scope="col" class="pb-1 pe-2 text-start font-medium">{{ __('Remaining quantity') }}</th>
                <th scope="col" class="w-24 pb-1 text-start font-medium sm:w-32">{{ __('Return quantity') }}</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            @foreach($lines as $line)
                <tr>
                    <th scope="row" class="py-1 pe-2 text-start font-medium wrap-anywhere">{{ $line->name }}</th>
                    <td class="py-1 pe-2 tabular-nums"><bdi>{{ display_decimal($line->remaining_quantity) }} {{ $line->unit_code }}</bdi></td>
                    <td class="py-1">
                        <input type="hidden" name="lines[{{ $loop->index }}][line_id]" value="{{ $line->id }}">
                        <x-ui.input :name="'lines['.$loop->index.'][quantity]'" :id="'return-quantity-'.$line->id"
                            :aria-label="__('Return quantity').' · '.$line->name" :data-line-id="$line->id" x-model="quantities[$el.dataset.lineId]"
                            :value="$oldReturnLines->get($line->id)['quantity'] ?? ''" :error="$errors->first('lines.'.$loop->index.'.quantity')" inputmode="decimal" />
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <dl x-cloak x-show="returned" aria-live="polite" class="grid grid-cols-2 gap-2 rounded-lg bg-slate-50 p-2 text-sm dark:bg-slate-800 sm:grid-cols-3">
        <div><dt>{{ __('Return total') }}</dt><dd><bdi x-text="returned?.total"></bdi></dd></div>
        <div><dt>{{ __('Outstanding after return') }}</dt><dd><bdi x-text="returned?.remaining"></bdi></dd></div>
        <div><dt>{{ __('Available credit') }}</dt><dd><bdi x-text="returned?.available"></bdi></dd></div>
    </dl>
    <div class="flex flex-wrap items-start gap-2">
        <div class="ui-toolbar-filter">
            <label for="document-action-3-mode" class="text-xs text-slate-600 dark:text-slate-400">{{ __('Return handling') }}</label>
            <x-ui.select x-model="mode" id="document-action-3-mode" name="mode" :options="['credit' => __('Partner credit'), 'refund' => __('Cash refund')]" />
        </div>
        <div class="min-w-0 flex-[1_1_12rem]">
            <x-ui.input id="document-action-3-reason" name="reason" :value="old('reason')" :aria-label="__('Reason')" :placeholder="__('Reason')" required />
        </div>
        <div x-show="mode === 'refund'" x-cloak class="grid w-full basis-full gap-2 rounded-lg bg-slate-50 p-2 dark:bg-slate-800 md:grid-cols-3">
            <x-ui.select id="document-action-3-refund-cashier_id-" name="refund[cashier_id]" x-model="cashierId" :value="old('refund.cashier_id')" :error="$errors->first('refund.cashier_id')" x-bind:disabled="mode !== 'refund'" x-bind:required="mode === 'refund'" :label="__('Refund cashier')" :options="$cashiers" />
            <x-ui.input id="document-action-3-refund-amount-" name="refund[amount]" x-model="amount" inputmode="decimal" :value="old('refund.amount')" :error="$errors->first('refund.amount')" x-bind:disabled="mode !== 'refund'" x-bind:required="mode === 'refund'" :label="__('Refund amount in cashier currency')" />
            <x-ui.input id="document-action-3-refund-rate-" name="refund[rate]" x-model="rateOverride" inputmode="decimal" :value="old('refund.rate')" :error="$errors->first('refund.rate')" x-bind:disabled="mode !== 'refund'" :label="__('Optional exchange rate override')" />
            <x-ui.settlement-preview class="col-span-full" />
        </div>
        <x-ui.button type="submit">{{ __('Return materials') }}</x-ui.button>
    </div>
</form>
</x-ui.document-section>
@endif
<x-ui.document-section :open="true" :title="__('Returns and partner credits')">
@foreach($returns as $return)<div class="rounded-lg border p-3"><p>{{ $return->reason }} · {{ __('Return total') }} {{ display_money($return->amount) }} · {{ __('Available credit') }} {{ display_money($credits[$return->id]) }} · {{ __('Credit reference') }} {{ $return->id }}</p>
@if(tenant_can('documents.'.$document->kind.'.refund') && (string) $credits[$return->id] !== '0.00000000')<form method="POST" action="{{ route('tenant.documents.refund', $document->id) }}" class="grid gap-3 md:grid-cols-3"
    x-data="tradePayment(@js($credits[$return->id]), @js($cashierRates), @js($cashiers->keys()->first()), '', @js(\App\Support\MoneyDisplay::precision()), @js($document->currency_code))">
@csrf<input type="hidden" name="return_id" value="{{ $return->id }}"><input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::ulid() }}"><x-ui.select :id="'refund-cashier-'.$return->id" name="cashier_id" x-model="cashierId" :label="__('Cashier')" :options="$cashiers"/><x-ui.input :id="'refund-amount-'.$return->id" name="amount" x-model="amount" inputmode="decimal" :label="__('Refund amount in cashier currency')"/><x-ui.input :id="'refund-rate-'.$return->id" name="rate" x-model="rateOverride" inputmode="decimal" :label="__('Optional exchange rate override')"/><x-ui.input :id="'refund-reason-'.$return->id" name="reason" :label="__('Reason')"/><x-ui.settlement-preview class="col-span-full" remaining-label="Credit after refund" /><x-ui.button type="submit">{{ __('Refund credit') }}</x-ui.button></form>
@endif</div>
@endforeach
@if($returns->isEmpty())<p class="text-sm text-slate-500">{{ __('No returns yet.') }}</p>@endif
{{ $returns->links() }}
</x-ui.document-section>

</x-ui.record-panel>
<x-ui.record-panel name="credits">
@if($bill && tenant_can('documents.'.$document->kind.'.apply-credit'))
<x-ui.document-section :open="true" :title="__('Apply partner credit')" :description="__('Use an existing credit for this partner and currency.')" class="print:hidden">
<form method="POST" action="{{ route('tenant.documents.apply-credit', $document->id) }}" class="grid items-end gap-4 md:grid-cols-2 xl:grid-cols-3">
@csrf
<input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::ulid() }}"><x-ui.input id="document-action-6-return_id" name="return_id" :label="__('Credit reference')" required/><x-ui.input id="document-action-6-amount" name="amount" :label="__('Amount in bill currency')" required/><x-ui.input id="document-action-6-reason" name="reason" :label="__('Reason')" required/><x-ui.button type="submit">{{ __('Apply partner credit') }}</x-ui.button></form>
</x-ui.document-section>
@endif
<x-ui.document-section :open="true" :title="__('Credit applications')">
@foreach($applications as $application)
<p>{{ display_money($application->amount) }} {{ $document->currency_code }} · {{ $application->reason }} · {{ __('Credit reference') }} {{ $application->trade_return_id }} · <a href="{{ route('tenant.documents.show', $application->target_document_id) }}">{{ __('Target document') }}</a></p>
@endforeach
{{ $applications->links() }}
@if($applications->isEmpty())<p class="text-sm text-slate-500">{{ __('No credit applications yet.') }}</p>@endif
</x-ui.document-section>

</x-ui.record-panel>
</x-ui.record-tabs>
</div>
@endsection
