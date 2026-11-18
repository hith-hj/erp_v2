@extends('layouts.tenant')
@section('title', __('database-create.title'))
@section('heading', __('database-create.title'))
@section('subtitle', __('database-create.intro'))
@section('actions')
    @can('databases.manage-access')
    <x-ui.button :href="route('tenant.database-management.index')" variant="secondary">{{ __('Database access control') }}</x-ui.button>
    @endcan
    <x-ui.button :href="route('tenant.operational-databases.index')" variant="secondary">{{ __('Select a database') }}</x-ui.button>
@endsection
@section('content')
    <div class="max-w-7xl">
        <x-ui.card :title="__('database-create.details')">
            <form method="POST" action="{{ route('tenant.database-management.store') }}" class="space-y-5" x-data="{ copyMode: @js(old('copy_mode', old('copy_source') ? 'include' : 'empty')) }">
                @csrf
                @error('database')
                 <x-ui.alert type="danger">
                 {{ $message }}
                 </x-ui.alert>
                 @enderror
                <x-ui.input name="name" :label="__('database-create.name')" :value="old('name')" :placeholder="__('database-create.example')" maxlength="255" />
                <p class="text-sm text-slate-600 dark:text-slate-400">{{ __('database-create.name_help') }}</p>
                @can('databases.select')
                <x-ui.checkbox name="is_default" value="1" :checked="(bool) old('is_default', false)" :label="__('database-create.default')" />
                <p class="text-sm text-slate-600 dark:text-slate-400">{{ __('database-create.default_help') }}</p>
                @endcan
                @can('databases.copy')
                <fieldset class="space-y-3 rounded-lg border border-slate-200 p-4 dark:border-slate-700">
                    <legend class="px-2 font-medium">{{ __('database-create.content') }}</legend>
                    <p class="text-sm text-slate-600 dark:text-slate-400">{{ __('database-create.copy_help') }}</p>
                    <x-ui.select name="copy_mode" x-model="copyMode" :label="__('database-create.start_with')"
                        :options="['empty' => __('database-create.empty'), 'include' => __('database-create.include'), 'exclude' => __('database-create.exclude')]" />
                    <p x-show="copyMode === 'empty'" class="text-sm text-slate-600 dark:text-slate-400">{{ __('Creates all tables without business records or sample data.') }}</p>
                    <div x-show="copyMode !== 'empty'" x-cloak class="space-y-3">
                        <x-ui.select name="copy_source" :selected="old('copy_source')" :label="__('database-create.source')" :placeholder="__('Select a database')"
                            x-bind:disabled="copyMode === 'empty'"
                            :options="$sources->filter(fn ($source) => auth('tenant')->user()->canAccessDatabase($source))->pluck('name', 'id')->all()" />
                        <p class="text-sm font-medium" x-text="copyMode === 'exclude' ? @js(__('Select tables to exclude from copying')) : @js(__('Select tables to copy'))"></p>
                        @php
                            $copyCatalog = app(\App\Services\Database\OperationalCopyCatalog::class);
                            $copyOptions = $copyCatalog->options();
                        @endphp
                        <div class="grid gap-3 sm:grid-cols-2">
                        @foreach ($copyOptions as $table => $label)
                            <div class="space-y-1 rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                            <x-ui.checkbox name="copy_tables[]" :id="'copy-table-'.$table" :value="$table" x-bind:disabled="copyMode === 'empty'"
                                :checked="in_array($table, old('copy_tables', []))" :label="$label" />
                            @if ($copyCatalog->relatedTables($table) !== [])
                                <x-ui.help :text="__('Related tables: :tables', ['tables' => collect($copyCatalog->relatedTables($table))->map(fn ($related) => $copyOptions[$related])->implode(', ')])" />
                            @endif
                            </div>
                        @endforeach
                        </div>
                        <x-ui.help :text="__('Required related tables are included automatically. Exclusions that remove required data must also exclude the dependent tables.')" />
                        <x-ui.help x-show="copyMode === 'exclude'" :text="__('Excluded tables remain empty. No tables are deleted from either database.')" />
                        <x-ui.help :text="__('archived-data.copy_help')" />
                        @error('copy_tables') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                </fieldset>
                @else
                    <input type="hidden" name="copy_mode" value="empty">
                @endcan
                @can('databases.manage-access')
                <x-ui.document-section :title="__('database-create.access')" :open="old('grant_mode', 'creator') !== 'creator'">
                    <p class="mb-4 text-sm text-slate-600 dark:text-slate-400">{{ __('database-create.access_help') }}</p>
                    <x-ui.database-grants :sources="$sources" :users="$grantUsers" :active-user-count="$activeUserCount" creator />
                </x-ui.document-section>
                @endcan
                <div class="flex flex-wrap items-center gap-3 border-t border-slate-200 pt-5 dark:border-slate-700">
                    <x-ui.button type="submit">{{ __('database-create.submit') }}</x-ui.button>
                    <x-ui.button :href="route('tenant.operational-databases.index')" variant="secondary">{{ __('Cancel') }}</x-ui.button>
                </div>
            </form>
        </x-ui.card>

    </div>
@endsection
