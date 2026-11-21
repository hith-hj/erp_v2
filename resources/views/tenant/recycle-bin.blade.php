@extends('layouts.tenant')
@section('heading', __('recycle.title'))
@section('actions')
<x-ui.help :text="__('recycle.description')"/>
@endsection
@section('content')
    <div class="space-y-5">
      {{--  <x-ui.resource-header :title="__('recycle.title')" icon="trash" :description="" />--}}
        <form method="GET" class="grid grid-cols-[minmax(0,1fr)_minmax(0,2fr)_auto] items-end gap-3">
            <div class="min-w-0">
                <x-ui.select name="resource" :label="__('recycle.module')" :options="collect($resources)->mapWithKeys(fn ($definition, $key) => [$key => $definition[1]])->all()" :selected="$resource" class="[color-scheme:light] dark:[color-scheme:dark]" />
            </div>
            <div class="min-w-0">
                <x-ui.input name="q" :label="__('Search')" :value="request('q')" maxlength="100" />
            </div>
            <x-ui.button type="submit">{{ __('Search') }}</x-ui.button>
        </form>
        @if (! $resources[$resource][4])<p class="text-sm text-muted">{{ __('recycle.immutable') }}</p>@endif
        @error('record')<p role="alert" class="text-danger">{{ $message }}</p>@enderror
        <x-ui.table>
            <x-slot:head><tr><x-ui.table.heading>{{ __('Name') }}</x-ui.table.heading><x-ui.table.heading>{{ __('recycle.archived') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Actions') }}</x-ui.table.heading></tr></x-slot:head>
            @forelse ($records as $record)
                <x-ui.table.row>
                    <x-ui.table.cell>
                        @if ($resource === 'accounts'){{ $record->material?->name }} / {{ $record->accountType?->name }}
                        @elseif ($resource === 'assignments'){{ $record->inventory?->name }} / {{ $record->material?->name }}
                        @else{{ $record->getAttribute($resources[$resource][3]) ?: $record->id }}@endif
                        <div class="text-xs text-muted">{{ $record->id }}</div>
                    </x-ui.table.cell>
                    <x-ui.table.cell>{{ workspace_datetime($record->deleted_at, 'Y-m-d H:i') }}</x-ui.table.cell>
                    <x-ui.table.cell>
                        @if ($resources[$resource][4])
                            <form method="POST" action="{{ route('tenant.recycle-bin.restore', [$resource, $record->id]) }}" data-confirm="{{ __('recycle.confirm') }}">
                                @csrf<input type="hidden" name="version" value="{{ $record->version }}">
                                <x-ui.button type="submit" variant="secondary" size="sm">{{ __('Restore') }}</x-ui.button>
                            </form>
                        @else<span class="text-sm text-muted">{{ __('recycle.history') }}</span>@endif
                    </x-ui.table.cell>
                </x-ui.table.row>
            @empty
                <x-ui.table.row><x-ui.table.cell colspan="3">{{ __('No records found.') }}</x-ui.table.cell></x-ui.table.row>
            @endforelse
        </x-ui.table>
        <x-ui.table.pagination :paginator="$records" />
        <p class="text-sm text-muted">{{ __('recycle.databases') }} <a class="text-accent underline" href="{{ route('tenant.operational-databases.index') }}">{{ __('Databases') }}</a></p>
    </div>
@endsection
