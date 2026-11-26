@extends('layouts.tenant')
@section('title', $role->exists ? __('Edit role') : __('New role'))
@section('heading', $role->exists ? __('Edit role') : __('New role'))
@section('content')
    @if ($role->name === 'admin')
        <x-ui.card><p>{{ __('The administrator role is protected.') }}</p></x-ui.card>
    @else
        <form method="POST" action="{{ $role->exists ? route('tenant.roles.update', $role) : route('tenant.roles.store') }}" class="space-y-4"
              x-data="{ query: '', original: @js($role->exists ? $role->permissions->modelKeys() : []), selected: [], update() { this.selected = [...this.$el.querySelectorAll('input[name=\'permissions[]\']:checked')].map(input => input.value) } }"
              x-init="update()" x-on:change="update()">
            @csrf
            @if ($role->exists) @method('PUT') @endif
            <x-ui.input name="name" :label="__('Role name')" :value="old('name', $role->name)" :hint="__('Use lowercase letters, numbers, underscores, or hyphens; start with a letter.')" required maxlength="100" />
            <x-ui.card :title="__('Permissions')" :subtitle="__('permissions.help')">
                <div class="mb-3 max-w-sm"><x-ui.input id="permission-search" type="search" :label="__('Search permissions')" x-model="query" /></div>
                <p x-cloak x-show="query.trim() && ![...$refs.groups.querySelectorAll('[data-permission-group]')].some(group => group.textContent.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase()))"
                   class="mb-2 text-sm" role="status">{{ __('No results match these filters.') }}</p>
                @foreach ($errors->get('permissions') as $message)
                    <p role="alert" class="mb-3 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                @endforeach
                @foreach ($errors->get('permissions.*') as $messages)
                    @foreach ($messages as $message)
                        <p role="alert" class="mb-3 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
                    @endforeach
                @endforeach
                @php($selectedPermissions = session()->hasOldInput() ? old('permissions', []) : ($role->exists ? $role->permissions->modelKeys() : []))
                <div x-ref="groups" class="grid items-start gap-3 md:grid-cols-2 xl:grid-cols-3">
                    @foreach ($permissionGroups as $resource => $permissions)
                        <fieldset data-permission-group x-show="$el.textContent.toLocaleLowerCase().includes(query.trim().toLocaleLowerCase())"
                                  class="min-w-0 rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                            <legend class="px-1 text-sm font-semibold">{{ str_starts_with($resource, 'documents.') ? __('permissions.document_kinds.'.substr($resource, 10)) : __('permissions.resources.'.$resource) }}</legend>
                            <div class="space-y-2">
                                @foreach ($permissions as $permission)
                                    @php($operation = Illuminate\Support\Str::afterLast($permission->name, '.'))
                                    <div class="flex items-center gap-1">
                                        <x-ui.checkbox name="permissions[]" :id="'permission-'.$permission->id" :value="$permission->id" :label="__('permissions.actions.'.$operation)" :checked="in_array($permission->id, $selectedPermissions, true)" />
                                        @if ($operation === '*')
                                            <x-ui.help :text="__('permissions.wildcard_help')" :label="__('permissions.actions.*')" />
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </fieldset>
                    @endforeach
                </div>
            </x-ui.card>
            <div class="sticky bottom-1 flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white p-2 dark:border-slate-700 dark:bg-slate-900">
                <p class="text-sm" role="status">{{ __('Permission changes') }}
                    <bdi><span x-text="'+' + selected.filter(id => !original.includes(id)).length"></span> /
                    <span x-text="'−' + original.filter(id => !selected.includes(id)).length"></span></bdi>
                </p>
                <x-ui.button type="submit">{{ __('Save role') }}</x-ui.button>
            </div>
        </form>
    @endif
    <div class="mt-4"><x-ui.button :href="route('tenant.roles.index')" variant="secondary">{{ __('Back to roles') }}</x-ui.button></div>
@endsection
