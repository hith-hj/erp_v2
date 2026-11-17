@extends('layouts.tenant')
@php($title = $resource === 'accounts' ? __('Material cost accounts') : __('Cashiers'))
@section('heading', $title)
@section('actions')
    <x-ui.catalogue-export :resource="$resource" />
    @if (tenant_can($resource.'.create'))<x-ui.button :href="route('tenant.'.$resource.'.create')" icon="plus-lg">{{ __('New record') }}</x-ui.button>@endif
@endsection
@section('content')
    <div class="space-y-5">
        <x-ui.resource-header :title="$title" :icon="$resource === 'accounts' ? 'journal-bookmark' : 'safe'" :eyebrow="__('Operations')" :description="$resource === 'accounts' ? __('Classify material costs for expenses and manufacturing.') : __('Open a cashier to review its balance and cash history.')" />
        <x-ui.table.toolbar />
        <x-ui.table>
            <x-slot:head><tr>
                <x-ui.table.heading>{{ $resource === 'accounts' ? __('Material') : __('Name') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ $resource === 'accounts' ? __('Account type') : (tenant_can('cashiers.view') ? __('Balance') : __('Currency')) }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Status') }}</x-ui.table.heading>
                <x-ui.table.heading>{{ __('Actions') }}</x-ui.table.heading>
            </tr></x-slot:head>
            @forelse ($records as $record)
                <x-ui.table.row>
                    <x-ui.table.cell class="font-semibold">@if ($resource === 'cashiers')<a href="{{ route('tenant.cashiers.show', $record->id) }}" class="inline-flex items-center gap-3 hover:text-accent"><span class="grid size-9 place-items-center rounded-lg bg-primary/10 text-accent"><x-ui.icon name="safe" /></span>{{ $record->name }}</a>@else{{ $record->material?->name }}@endif
                        @if ($resource === 'cashiers' && $record->is_default)<x-ui.badge tone="info">{{ __('Default') }}</x-ui.badge>@endif
                    </x-ui.table.cell>
                    <x-ui.table.cell>
                        @if ($resource === 'accounts'){{ $record->accountType?->name }}@else<span dir="ltr" class="font-mono">@if (tenant_can('cashiers.view')){{ display_decimal($record->balance) }} @endif{{ $record->currency?->code }}</span>@endif
                    </x-ui.table.cell>
                    <x-ui.table.cell><x-ui.badge :tone="$record->is_active ? 'success' : 'neutral'">{{ $record->is_active ? __('Active') : __('Inactive') }}</x-ui.badge></x-ui.table.cell>
                    <x-ui.table.cell><div class="flex flex-wrap gap-2">
                        @if (tenant_can($resource.'.update'))<x-ui.button :href="route('tenant.'.$resource.'.edit', $record->id)" variant="secondary" size="sm">{{ __('Edit') }}</x-ui.button>@endif
                        @if ($resource === 'cashiers')<x-ui.button :href="route('tenant.cashiers.show', $record->id)" variant="ghost" size="sm">{{ __('Open cashier') }}</x-ui.button>@endif
                        @if ($resource === 'accounts' && tenant_can($resource.'.delete'))
                            <form method="POST" action="{{ route('tenant.'.$resource.'.destroy', $record->id) }}" data-confirm="{{ __('Archive this record?') }}">@csrf @method('DELETE')<input type="hidden" name="version" value="{{ $record->version }}"><x-ui.button type="submit" variant="outline-danger" size="sm">{{ __('Archive') }}</x-ui.button></form>
                        @endif
                    </div></x-ui.table.cell>
                </x-ui.table.row>
            @empty
                <x-ui.table.row><x-ui.table.cell colspan="4"><x-ui.empty-state icon="journal" :title="__('No records found.')" /></x-ui.table.cell></x-ui.table.row>
            @endforelse
        </x-ui.table>
        <x-ui.table.pagination :paginator="$records" />
    </div>
@endsection
