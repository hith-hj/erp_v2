@extends('layouts.tenant')

@section('heading', $resource->label())

@section('actions')
    <x-ui.catalogue-export :resource="$resource->value" />
    @if (tenant_can($resource->value.'.create'))
        <x-ui.button :href="route('tenant.'.$resource->value.'.create')" icon="plus-lg">{{ __('Create') }}</x-ui.button>
        @if ($resource !== \App\Enums\ReferenceResource::CURRENCIES)
            <x-ui.button :href="route('tenant.'.$resource->value.'.batch')" variant="secondary">{{ __('Create several') }}</x-ui.button>
        @endif
    @endif
@endsection

@section('content')
    <div class="space-y-4">
        @include('tenant.reference-data.intro')
        <x-ui.table.toolbar>
            @if ($resource === \App\Enums\ReferenceResource::PARTNERS)
                <div class="lg:w-56"><x-ui.select name="type" :label="__('Partner type')" :options="$types->pluck('name', 'id')" :value="request('type')" :placeholder="__('All types')" /></div>
            @endif
        </x-ui.table.toolbar>
        <div class="flex items-center justify-between gap-3 px-1">
            <h2 class="text-sm font-semibold">{{ $resource->label() }} <span class="ms-2 text-slate-500 dark:text-slate-400">{{ number_format($records->total()) }}</span></h2>
            @if (request()->filled('search') || request()->filled('type'))
                <x-ui.badge tone="info">{{ __('Filtered results') }}</x-ui.badge>
            @endif
        </div>
        <x-ui.table>
            <x-slot:head>
                <tr>
                    <x-ui.table.heading sort="name">{{ __('Name') }}</x-ui.table.heading>
                    @if ($resource->hasCode())
                        <x-ui.table.heading sort="code">{{ __('Code') }}</x-ui.table.heading>
                    @endif
                    @if ($resource === \App\Enums\ReferenceResource::PARTNERS)
                        <x-ui.table.heading>{{ __('Partner types') }}</x-ui.table.heading>
                    @endif
                    @if ($resource === \App\Enums\ReferenceResource::CURRENCIES)
                        <x-ui.table.heading>{{ __('Rate to default') }}</x-ui.table.heading>
                        <x-ui.table.heading>{{ __('Default') }}</x-ui.table.heading>
                    @endif
                    @if ($resource === \App\Enums\ReferenceResource::PARTNERS)
                        <x-ui.table.heading>{{ __('Status') }}</x-ui.table.heading>
                    @endif

                    @if ($partnerSummaries !== null)<x-ui.table.heading>{{ __('Financial position') }}</x-ui.table.heading>@endif
                    <x-ui.table.heading>{{ __('Actions') }}</x-ui.table.heading>
                </tr>
            </x-slot:head>
            @forelse ($records as $record)
                <x-ui.table.row>
                    <x-ui.table.cell><a href="{{ route('tenant.'.$resource->value.'.show', $record->id) }}" class="font-semibold text-slate-900 hover:text-accent dark:text-slate-100">{{ $record->name }}</a></x-ui.table.cell>
                    @if ($resource->hasCode())
                        <x-ui.table.cell><span class="rounded-md bg-slate-100 px-2 py-1 font-mono text-xs dark:bg-slate-800" dir="ltr">{{ $record->code }}</span></x-ui.table.cell>
                    @endif
                    @if ($resource === \App\Enums\ReferenceResource::PARTNERS)
                        <x-ui.table.cell><div class="flex flex-wrap gap-1">@foreach ($record->types as $type)<x-ui.badge>{{ $type->name }}</x-ui.badge>@endforeach</div></x-ui.table.cell>
                    @endif
                    @if ($resource === \App\Enums\ReferenceResource::CURRENCIES)
                        <x-ui.table.cell><span class="font-mono tabular-nums" dir="ltr">{{ display_decimal($record->rate_to_default) }}</span></x-ui.table.cell>
                        <x-ui.table.cell>@if ($record->is_default)<x-ui.badge tone="success" icon="star-fill">{{ __('Default') }}</x-ui.badge>@else<span class="text-slate-400">—</span>@endif</x-ui.table.cell>
                    @endif
                    @if ($resource === \App\Enums\ReferenceResource::PARTNERS)
                        <x-ui.table.cell><x-ui.badge :tone="$record->is_active ? 'success' : 'neutral'">{{ $record->is_active ? __('Active') : __('Inactive') }}</x-ui.badge></x-ui.table.cell>
                    @endif
                    @if ($partnerSummaries !== null)
                        <x-ui.table.cell>@include('tenant.partners.summary', ['summary' => $partnerSummaries[$record->id] ?? [], 'compact' => true])</x-ui.table.cell>
                    @endif
                    <x-ui.table.actions>
                        <x-ui.table.action :href="route('tenant.'.$resource->value.'.show', $record->id)" icon="eye">{{ __('View') }}</x-ui.table.action>
                        @if (tenant_can($resource->value.'.update'))
                            <x-ui.table.action :href="route('tenant.'.$resource->value.'.edit', $record->id)" icon="pencil">{{ __('Edit') }}</x-ui.table.action>
                        @endif
                    </x-ui.table.actions>
                </x-ui.table.row>
            @empty
                <x-ui.table.row><x-ui.table.cell :colspan="2 + (int) $resource->hasCode() + ($resource === \App\Enums\ReferenceResource::CURRENCIES ? 2 : 0) + ($resource === \App\Enums\ReferenceResource::PARTNERS ? 2 : 0) + (int) ($partnerSummaries !== null)"><x-ui.empty-state :icon="$resource->icon()" :title="__('No records found.')">{{ __('Create a record or adjust your filters to get started.') }}</x-ui.empty-state></x-ui.table.cell></x-ui.table.row>
            @endforelse
        </x-ui.table>
        <x-ui.table.pagination :paginator="$records" />
    </div>
@endsection
