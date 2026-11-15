@extends('layouts.tenant')
@section('heading', $document->reference ?: __('Trade document'))
@section('subtitle', ($document->kind === 'purchase' ? __('Purchase') : __('Sale')).' · '.__(ucfirst($document->status)))
@section('actions')
<div class="flex items-center justify-between gap-3 print:hidden">
<x-ui.button variant="ghost" :href="route('tenant.documents.index')">← {{ __('Purchases and sales') }}</x-ui.button>
@if(tenant_can('documents.export'))
<x-ui.button variant="secondary" type="button" onclick="window.print()">{{ __('Print') }}</x-ui.button>
@endif
</div>
@endsection
@section('content')
<div class="mx-auto max-w-7xl space-y-6 pb-8">

<x-ui.record-tabs :sections="['details' => ['Record details', 'receipt'], 'payments' => ['Payments and refunds', 'wallet2'], 'returns' => ['Returns and partner credits', 'arrow-return-left'], 'credits' => ['Credit applications', 'journal-bookmark']]">
<x-ui.record-panel name="details">
<section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-700 dark:bg-slate-900 sm:p-6">
    <p class="break-all text-xs text-slate-500">{{ __('Reference') }}: {{ $document->id }}</p>
    <dl class="mt-4 grid gap-4 border-t border-slate-100 pt-5 dark:border-slate-800 sm:grid-cols-3">
        <div><dt class="text-xs text-slate-500">{{ __('Partner') }}</dt><dd class="mt-1 font-medium">{{ $partner->name }}</dd></div>
        <div><dt class="text-xs text-slate-500">{{ __('Inventory') }}</dt><dd class="mt-1 font-medium">{{ $inventory->name }}</dd></div>
        <div><dt class="text-xs text-slate-500">{{ __('Currency') }}</dt><dd class="mt-1 font-medium">{{ $document->currency_code }}</dd></div>
    </dl>
    <div class="mt-6 grid gap-3 sm:grid-cols-2">
        <div class="rounded-lg bg-slate-50 p-4 dark:bg-slate-800"><p class="text-xs text-slate-500">{{ __('Total') }}</p><p class="mt-1 break-all text-xl font-semibold tabular-nums">{{ display_decimal($document->total) }} <span class="text-sm font-normal text-slate-500">{{ $document->currency_code }}</span></p></div>
        <div class="rounded-lg bg-primary/5 p-4 ring-1 ring-inset ring-primary/15"><p class="text-xs text-slate-500">{{ __('Outstanding') }}</p><p class="mt-1 break-all text-xl font-semibold tabular-nums">{{ display_decimal($bill?->outstanding ?? '—') }} <span class="text-sm font-normal text-slate-500">{{ $document->currency_code }}</span></p></div>
    </div>
    @if($document->note)<p class="mt-4 whitespace-pre-line text-sm text-slate-600 dark:text-slate-300">{{ $document->note }}</p>@endif
    <details class="mt-4 text-xs text-slate-500"><summary class="cursor-pointer">{{ __('Additional details') }}</summary><p class="mt-2">{{ __('Mark') }}: {{ $document->mark }} · {{ __('Level') }}: {{ $document->level }} · {{ __('Recorded discount (informational)') }}: {{ display_decimal($document->recorded_discount) }}</p></details>
</section>
<div class="flex flex-wrap items-center gap-3 print:hidden">
@if($document->status === 'draft' && tenant_can('documents.update'))<x-ui.button :href="route('tenant.documents.edit', $document->id)">{{ __('Edit draft') }}</x-ui.button>
@endif
@foreach(['save' => 'draft', 'check' => 'saved', 'audit' => 'checked', 'delete' => 'draft'] as $operation => $required)
@if($document->status === $required && tenant_can('documents.'.$operation))<form method="POST" action="{{ route('tenant.documents.'.($operation === 'delete' ? 'destroy' : $operation), $document->id) }}" class="inline-block">
@csrf @if($operation === 'delete') @method('DELETE') @endif<input type="hidden" name="version" value="{{ $document->version }}"><x-ui.button type="submit">{{ __(['save' => 'Save and post stock', 'check' => 'Check document', 'audit' => 'Audit document', 'delete' => 'Delete draft'][$operation]) }}</x-ui.button></form>
@endif
@endforeach
</div>
<h2 class="text-base font-semibold">{{ __('Materials') }}</h2>
<x-ui.table><x-slot:head><tr><x-ui.table.heading>{{ __('Material') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Quantity') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Unit price') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Total') }}</x-ui.table.heading></tr></x-slot:head>
@foreach($lines as $line)<x-ui.table.row><x-ui.table.cell>{{ $line->name }}</x-ui.table.cell><x-ui.table.cell>{{ display_decimal($line->quantity) }} {{ $line->unit_code }}</x-ui.table.cell><x-ui.table.cell>{{ display_decimal($line->unit_price) }}</x-ui.table.cell><x-ui.table.cell>{{ display_decimal($line->total) }}</x-ui.table.cell></x-ui.table.row>
@endforeach</x-ui.table>

</x-ui.record-panel>
<x-ui.record-panel name="payments">
@if($bill && tenant_can('documents.pay'))
<x-ui.document-section :open="true" :title="__('Record payment')" :description="__('Choose a cashier and enter the amount received or paid.')" class="print:hidden">
<form method="POST" action="{{ route('tenant.documents.pay', $document->id) }}" class="grid items-end gap-4 md:grid-cols-2 xl:grid-cols-3">
@csrf<input type="hidden" name="request_key" value="{{ old('request_key', (string) Illuminate\Support\Str::ulid()) }}"><x-ui.select id="document-action-2-cashier_id" name="cashier_id" :label="__('Cashier')" :options="$cashiers"/><x-ui.input id="document-action-2-amount" name="amount" :label="__('Amount in cashier currency')" required/><x-ui.input id="document-action-2-rate" name="rate" :label="__('Optional exchange rate override')" :hint="__('Bill currency units per one cashier currency unit. Leave blank to use the current configured rate.')"/><x-ui.input id="document-action-2-reason" name="reason" :label="__('Reason')" required/><x-ui.button type="submit">{{ __('Pay bill') }}</x-ui.button></form>
</x-ui.document-section>
@endif
<x-ui.document-section :title="__('Payments and refunds')" :open="true">
@foreach($settlements as $payment)
<p dir="ltr">{{ $payment->kind }} · {{ display_decimal($payment->cashier_amount) }} × {{ display_decimal($payment->accepted_rate) }} = {{ display_decimal($payment->bill_amount) }} {{ $document->currency_code }}</p>
@if(isset($reversed[$payment->id]))
<p>{{ __('Reversed') }}: {{ $reversed[$payment->id] }}</p>
@endif
@if(tenant_can('documents.correct') && !isset($reversed[$payment->id]))
<details class="my-3 rounded-lg border border-slate-200 p-3 dark:border-slate-700 print:hidden"><summary class="cursor-pointer text-xs font-medium text-red-600">{{ __('Reverse settlement') }}</summary><form method="POST" action="{{ route('tenant.documents.correct', $document->id) }}" class="mt-3 flex flex-wrap items-end gap-3">
@csrf<input type="hidden" name="settlement_id" value="{{ $payment->id }}"><input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::ulid() }}"><x-ui.input id="document-action-4-reason" name="reason" :label="__('Reason')" required/><x-ui.button type="submit">{{ __('Reverse settlement') }}</x-ui.button></form></details>
@endif

@endforeach
@if($settlements->isEmpty())<p class="text-sm text-slate-500">{{ __('No payments or refunds yet.') }}</p>@endif
{{ $settlements->links() }}
</x-ui.document-section>

</x-ui.record-panel>
<x-ui.record-panel name="returns">
@if($bill && tenant_can('documents.return'))
<x-ui.document-section :open="true" :title="__('Return materials')" :description="__('Enter only the quantities being returned.')" class="print:hidden">
<form method="POST" action="{{ route('tenant.documents.return', $document->id) }}" x-data="{ mode: @js(old('mode', 'credit')) }" class="space-y-4">
@csrf<input type="hidden" name="request_key" value="{{ old('request_key', (string) Illuminate\Support\Str::ulid()) }}">
@foreach($lines as $line)<label class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 py-2 text-sm dark:border-slate-800">{{ $line->name }}<input type="hidden" name="lines[{{ $loop->index }}][line_id]" value="{{ $line->id }}"><input class="rounded border p-2 dark:bg-slate-900" name="lines[{{ $loop->index }}][quantity]" placeholder="{{ __('Return quantity') }}"></label>
@endforeach
<x-ui.select x-model="mode" id="document-action-3-mode" name="mode" :label="__('Return handling')" :options="['credit' => __('Partner credit'), 'refund' => __('Cash refund')]"/><x-ui.input id="document-action-3-reason" name="reason" :label="__('Reason')" required/><div x-show="mode === 'refund'" x-cloak class="grid gap-4 rounded-lg bg-slate-50 p-4 dark:bg-slate-800 md:grid-cols-3"><x-ui.select id="document-action-3-refund-cashier_id-" name="refund[cashier_id]" :label="__('Refund cashier')" :options="$cashiers"/><x-ui.input id="document-action-3-refund-amount-" name="refund[amount]" :label="__('Refund amount in cashier currency')"/><x-ui.input id="document-action-3-refund-rate-" name="refund[rate]" :label="__('Optional exchange rate override')"/></div><x-ui.button type="submit">{{ __('Return materials') }}</x-ui.button></form>
</x-ui.document-section>
@endif
<x-ui.document-section :open="true" :title="__('Returns and partner credits')">
@foreach($returns as $return)<div class="rounded-lg border p-3"><p>{{ $return->reason }} · {{ __('Return total') }} {{ display_decimal($return->amount) }} · {{ __('Available credit') }} {{ display_decimal($credits[$return->id]) }} · {{ __('Credit reference') }} {{ $return->id }}</p>
@if(tenant_can('documents.refund') && (string) $credits[$return->id] !== '0.00000000')<form method="POST" action="{{ route('tenant.documents.refund', $document->id) }}" class="grid gap-3 md:grid-cols-3">
@csrf<input type="hidden" name="return_id" value="{{ $return->id }}"><input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::ulid() }}"><x-ui.select id="document-action-5-cashier_id" name="cashier_id" :label="__('Cashier')" :options="$cashiers"/><x-ui.input id="document-action-5-amount" name="amount" :label="__('Refund amount in cashier currency')"/><x-ui.input id="document-action-5-rate" name="rate" :label="__('Optional exchange rate override')"/><x-ui.input id="document-action-5-reason" name="reason" :label="__('Reason')"/><x-ui.button type="submit">{{ __('Refund credit') }}</x-ui.button></form>
@endif</div>
@endforeach
@if($returns->isEmpty())<p class="text-sm text-slate-500">{{ __('No returns yet.') }}</p>@endif
{{ $returns->links() }}
</x-ui.document-section>

</x-ui.record-panel>
<x-ui.record-panel name="credits">
@if($bill && tenant_can('documents.apply-credit'))
<x-ui.document-section :open="true" :title="__('Apply partner credit')" :description="__('Use an existing credit for this partner and currency.')" class="print:hidden">
<form method="POST" action="{{ route('tenant.documents.apply-credit', $document->id) }}" class="grid items-end gap-4 md:grid-cols-2 xl:grid-cols-3">
@csrf
<input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::ulid() }}"><x-ui.input id="document-action-6-return_id" name="return_id" :label="__('Credit reference')" required/><x-ui.input id="document-action-6-amount" name="amount" :label="__('Amount in bill currency')" required/><x-ui.input id="document-action-6-reason" name="reason" :label="__('Reason')" required/><x-ui.button type="submit">{{ __('Apply partner credit') }}</x-ui.button></form>
</x-ui.document-section>
@endif
<x-ui.document-section :open="true" :title="__('Credit applications')">
@foreach($applications as $application)
<p>{{ display_decimal($application->amount) }} {{ $document->currency_code }} · {{ $application->reason }} · {{ __('Credit reference') }} {{ $application->trade_return_id }} · <a href="{{ route('tenant.documents.show', $application->target_document_id) }}">{{ __('Target document') }}</a></p>
@endforeach
{{ $applications->links() }}
@if($applications->isEmpty())<p class="text-sm text-slate-500">{{ __('No credit applications yet.') }}</p>@endif
</x-ui.document-section>

</x-ui.record-panel>
</x-ui.record-tabs>
</div>
@endsection
