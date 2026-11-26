@extends('layouts.tenant')
@section('heading', __('Customer requests'))
@section('content')
<x-ui.table stacked :label="__('Customer requests')">
    <x-slot:toolbar>
        <x-ui.table.toolbar embedded :active-filters="filled($search) ? [$search] : []" :search-label="__('Search by reference or customer')"
            :reset-url="route('tenant.customer-orders.index', ['status' => $selectedStatus])">
            <x-slot:leading>
                <nav aria-label="{{ __('Request status') }}" class="flex flex-wrap gap-1 print:hidden">
                    @foreach(['submitted' => __('Pending review (:count)', ['count' => $pendingCount]), 'all' => __('All'), 'accepted' => __('Accepted'), 'rejected' => __('Rejected')] as $status => $statusLabel)
                        <x-ui.button size="sm" :href="route('tenant.customer-orders.index', ['status' => $status, 'search' => $search])"
                            :variant="$selectedStatus === $status ? 'primary' : 'secondary'"
                            :aria-current="$selectedStatus === $status ? 'page' : null">{{ $statusLabel }}</x-ui.button>
                    @endforeach
                </nav>
            </x-slot:leading>
            <input type="hidden" name="status" value="{{ $selectedStatus }}">
        </x-ui.table.toolbar>
    </x-slot:toolbar>
    <x-slot:head><tr role="row">
        <x-ui.table.heading>{{ __('Reference') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Customer') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Status') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Created at') }}</x-ui.table.heading>
    </tr></x-slot:head>
    @forelse($records as $record)
    <x-ui.table.row>
        <x-ui.table.cell class="ui-table-title-with-status"><a class="font-semibold text-accent hover:underline" href="{{ route('tenant.customer-orders.show', $record->id) }}"><bdi>{{ $record->reference ?: $record->id }}</bdi></a></x-ui.table.cell>
        <x-ui.table.cell :mobile-label="__('Customer')">{{ $partners[$record->partner_id] ?? '—' }}</x-ui.table.cell>
        <x-ui.table.cell class="ui-table-status"><x-ui.badge :tone="match($record->status) { 'submitted' => 'warning', 'accepted' => 'success', default => 'neutral' }">{{ $record->status === 'submitted' ? __('Pending review') : __(ucfirst($record->status)) }}</x-ui.badge></x-ui.table.cell>
        <x-ui.table.cell :mobile-label="__('Created at')"><bdi>{{ workspace_datetime($record->created_at) }}</bdi></x-ui.table.cell>
    </x-ui.table.row>
    @empty
        <x-ui.table.row><x-ui.table.cell colspan="4" mobile-wide>
            <p class="py-3 text-center text-sm text-slate-600 dark:text-slate-300">{{ filled($search) ? __('No requests match your search.') : ($selectedStatus === 'submitted' ? __('No requests are waiting for review.') : __('No customer requests in this view.')) }}</p>
        </x-ui.table.cell></x-ui.table.row>
    @endforelse
    <x-slot:footer><x-ui.table.pagination :paginator="$records" compact /></x-slot:footer>
</x-ui.table>
@endsection
