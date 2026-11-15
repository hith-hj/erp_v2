@extends('layouts.tenant')
@section('title', __('Provision operational database'))
@section('heading', __('Provision operational database'))
@section('subtitle', __('Create an empty operational database or copy records from an existing one.'))
@section('actions')
    @can('databases.manage-access')
    <x-ui.button :href="route('tenant.database-management.index')" variant="secondary">{{ __('Database access control') }}</x-ui.button>
    @endcan
    <x-ui.button :href="route('tenant.operational-databases.index')" variant="secondary">{{ __('Select a database') }}</x-ui.button>
@endsection
@section('content')
    <div class="max-w-4xl">
        <x-ui.card :title="__('Add operational database')">
            <form method="POST" action="{{ route('tenant.database-management.store') }}" class="space-y-5" x-data="{ copyMode: @js(old('copy_mode', old('copy_source') ? 'include' : 'empty')) }">
                @csrf
                <x-ui.input name="name" :label="__('Name')" :value="old('name')" />
                <x-ui.select name="driver" :label="__('Driver')" :selected="old('driver', 'sqlite')"
                             :options="['sqlite' => __('sqlite'), 'mysql' => __('mysql')]" />
                @can('databases.select')
                <x-ui.checkbox name="is_default" value="1" :label="__('Make default')" />
                @endcan
                @can('databases.copy')
                <fieldset class="space-y-3 rounded-lg border border-slate-200 p-4 dark:border-slate-700">
                    <legend class="px-2 font-medium">{{ __('Optional data copy') }}</legend>
                    <x-ui.select name="copy_mode" x-model="copyMode" :label="__('Initial database content')"
                        :options="['empty' => __('Empty database'), 'include' => __('Copy only selected tables'), 'exclude' => __('Copy all except selected tables')]" />
                    <x-ui.help x-show="copyMode === 'empty'" :text="__('Creates all tables without business records or sample data.')" />
                    <div x-show="copyMode !== 'empty'" x-cloak class="space-y-3">
                        <x-ui.select name="copy_source" :label="__('Source operational database')" :placeholder="__('Select a database')"
                            x-bind:disabled="copyMode === 'empty'"
                            :options="$sources->filter(fn ($source) => auth('tenant')->user()->canAccessDatabase($source))->pluck('name', 'id')->all()" />
                        <p class="text-sm font-medium" x-text="copyMode === 'exclude' ? @js(__('Select tables to exclude from copying')) : @js(__('Select tables to copy'))"></p>
                        @php
                            $copyCatalog = app(\App\Services\Database\OperationalCopyCatalog::class);
                            $copyOptions = $copyCatalog->options();
                        @endphp
                        @foreach ($copyOptions as $table => $label)
                            <x-ui.checkbox name="copy_tables[]" :id="'copy-table-'.$table" :value="$table" x-bind:disabled="copyMode === 'empty'"
                                :checked="in_array($table, old('copy_tables', []))" :label="$label" />
                            @if ($copyCatalog->relatedTables($table) !== [])
                                <x-ui.help :text="__('Related tables: :tables', ['tables' => collect($copyCatalog->relatedTables($table))->map(fn ($related) => $copyOptions[$related])->implode(', ')])" />
                            @endif
                        @endforeach
                        <x-ui.help :text="__('Required related tables are included automatically. Exclusions that remove required data must also exclude the dependent tables.')" />
                        <x-ui.help x-show="copyMode === 'exclude'" :text="__('Excluded tables remain empty. No tables are deleted from either database.')" />
                        <x-ui.help :text="__('Copies all selected records, including archived records. Sample data is skipped.')" />
                        @error('copy_tables') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                </fieldset>
                @else
                    <input type="hidden" name="copy_mode" value="empty">
                @endcan
                @can('databases.manage-access')
                <x-ui.database-grants :sources="$sources" :users="$grantUsers" :active-user-count="$activeUserCount" creator />
                @endcan
                <x-ui.button type="submit">{{ __('Provision database') }}</x-ui.button>
            </form>
        </x-ui.card>

    </div>
@endsection
