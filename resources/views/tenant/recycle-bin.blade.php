@extends('layouts.tenant')
@section('heading', __('recycle.title'))
@section('actions')
<x-ui.help :text="__('recycle.description')"/>
@endsection
@section('content')
    <div class="space-y-5">
        @php
            $restoreAllowed = $resources[$resource][4] && tenant_can($resource === 'assignments' ? 'inventories.assign' : $resources[$resource][2].'.update');
            $blocked = $restoreAllowed ? app(\App\Services\Tenancy\RecycleBin::class)->blockedRecords($records) : [];
        @endphp
        @if (! $resources[$resource][4])<p class="text-sm text-muted">{{ __('recycle.immutable') }}</p>@endif
        @error('record')<p role="alert" class="text-danger">{{ $message }}</p>@enderror
        <x-ui.table>
            <x-slot:toolbar>
                <form method="GET" class="ui-toolbar ui-toolbar-embedded">
                    <div class="ui-toolbar-filter">
                        <label for="resource" class="text-xs text-slate-600 dark:text-slate-400">{{ __('recycle.module') }}</label>
                        <x-ui.select name="resource" :options="collect($resources)->mapWithKeys(fn ($definition, $key) => [$key => $definition[1]])->all()" :selected="$resource" class="[color-scheme:light] dark:[color-scheme:dark]" />
                    </div>
                    <div class="ui-toolbar-search">
                        <x-ui.input type="search" name="q" :aria-label="__('Search')" :placeholder="__('Search')" :value="request('q')" maxlength="100" />
                    </div>
                    <x-ui.button type="submit">{{ __('Search') }}</x-ui.button>
                </form>
            </x-slot:toolbar>
            <x-slot:head><tr><x-ui.table.heading>{{ __('Name') }}</x-ui.table.heading><x-ui.table.heading>{{ __('recycle.archived') }}</x-ui.table.heading><x-ui.table.heading>{{ __('Actions') }}</x-ui.table.heading></tr></x-slot:head>
            @forelse ($records as $record)
                @php($recordName = $resource === 'assignments' ? $record->inventory?->name.' / '.$record->material?->name : ($record->getAttribute($resources[$resource][3]) ?: $record->id))
                <x-ui.table.row>
                    <x-ui.table.cell>
                        @if ($resource === 'assignments'){{ $record->inventory?->name }} / {{ $record->material?->name }}
                        @else{{ $record->getAttribute($resources[$resource][3]) ?: $record->id }}@endif
                        <div class="text-xs text-muted">{{ $record->id }}</div>
                    </x-ui.table.cell>
                    <x-ui.table.cell>{{ workspace_datetime($record->deleted_at, 'Y-m-d H:i') }}</x-ui.table.cell>
                    <x-ui.table.cell>
                        @if ($restoreAllowed && isset($blocked[$record->id]))
                            <span class="text-sm text-amber-700 dark:text-amber-300">{{ __('recycle.dependencies') }}</span>
                        @elseif ($restoreAllowed)
                            <form method="POST" action="{{ route('tenant.recycle-bin.restore', [$resource, $record->id]) }}" data-confirm="{{ __('Restore :name?', ['name' => $recordName]) }}">
                                @csrf<input type="hidden" name="version" value="{{ $record->version }}">
                                <x-ui.button type="submit" variant="secondary" size="sm">{{ __('Restore') }}</x-ui.button>
                            </form>
                        @elseif ($resources[$resource][4])<span class="text-sm text-muted">{{ __('Restore permission is required.') }}</span>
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
