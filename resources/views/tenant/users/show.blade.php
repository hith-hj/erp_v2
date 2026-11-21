@extends('layouts.tenant')
@section('title', $managedUser->name)
@section('heading', $managedUser->name)
@section('subtitle', $managedUser->email)
@section('actions')
    <x-ui.button :href="route('tenant.users.index')" variant="secondary">{{ __('All users') }}</x-ui.button>
    @unless ($managedUser->trashed())
        <x-ui.button :href="route('tenant.users.edit', $managedUser)">{{ __('Edit user') }}</x-ui.button>
        <x-ui.button :href="route('tenant.users.databases', $managedUser)" variant="secondary">{{ __('Assign or revoke databases') }}</x-ui.button>
        @feature('apps.customers')
            <x-ui.button :href="route('tenant.users.customer-app', $managedUser->id)" variant="secondary">{{ __('Customers app') }}</x-ui.button>
        @endfeature
    @endunless
@endsection
@section('content')
    <div class="space-y-5">
        @php
            $recordSections = ['details' => ['Account', 'person'], 'permissions' => ['Effective permissions', 'shield-check'], 'audit' => ['Audit history', 'clock-history']];
            if (! $managedUser->trashed() && $managedUser->id !== auth('tenant')->id()) $recordSections['maintenance'] = ['Record maintenance', 'gear'];
        @endphp
        <x-ui.record-tabs :sections="$recordSections" :default="request('activity') !== null || request('page') !== null ? 'audit' : 'details'">
<x-ui.record-panel name="details">
        <x-ui.card :title="__('Account')">
            <dl class="space-y-2">
                <div><dt class="font-medium">{{ __('Status') }}</dt><dd>{{ $managedUser->trashed() ? __('Deleted') : ($managedUser->is_active ? __('Active') : __('Suspended')) }}</dd></div>
                <div><dt class="font-medium">{{ __('Roles') }}</dt><dd>{{ $managedUser->roles->pluck('name')->join(', ') ?: __('None') }}</dd></div>
                @foreach(['phone_number' => 'Phone', 'phone_number_secondary' => 'Secondary phone', 'address' => 'Address'] as $field => $label)
                    <div><dt class="font-medium">{{ __($label) }}</dt><dd>{{ $managedUser->profile?->{$field} ?: __('None') }}</dd></div>
                @endforeach

                <div><dt class="font-medium">{{ __('Database grants') }}</dt><dd>{{ $managedUser->databases_count }} · {{ __('Only active databases are accessible.') }}</dd></div>
            </dl>
            @if ($managedUser->trashed())
                <p class="mt-3">{{ __('This account has been deleted. Its audit history remains available below.') }}</p>
            @endif
        </x-ui.card>

</x-ui.record-panel>
<x-ui.record-panel name="permissions">
<x-ui.card :title="__('Effective permissions')"><dl class="text-sm">                <div><dt class="font-medium">{{ __('Effective permissions') }}</dt><dd class="break-words">{{ $managedUser->roles->flatMap(fn ($role) => $role->permissions)->concat($managedUser->permissions)->pluck('name')->unique()->sort()->join(', ') ?: __('None') }}</dd></div></dl></x-ui.card>
</x-ui.record-panel>
<x-ui.record-panel name="audit">
        <x-ui.card :title="__('Audit history')">
            <form method="GET" class="mb-4 flex items-end gap-3">
                <x-ui.select name="activity" :label="__('Activity')" :selected="request('activity', 'all')" :options="['all' => __('Performed by or concerning this user'), 'performed' => __('Performed by this user'), 'account' => __('Changes to this account')]" />
                <x-ui.button type="submit" variant="secondary">{{ __('Filter') }}</x-ui.button>
            </form>
            <div class="space-y-3">
                @forelse ($entries as $entry)
                    <details class="rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                        <summary class="cursor-pointer break-words">{{ workspace_datetime($entry->created_at) }} · {{ $entry->action_type }} · {{ __('Actor') }}: {{ $actorNames->get($entry->actor_id, $entry->actor_id ?? __('System')) }}</summary>
                        <p class="mt-2 break-all text-xs">{{ class_basename($entry->actionable_type) }} · {{ $entry->actionable_id }} @if ($entry->operational_database_ulid) - {{ __('Operational database') }} · {{ $entry->operational_database_ulid }} @endif</p>
                        <div class="mt-3 grid gap-3 sm:grid-cols-2">
                            <div><p class="font-medium">{{ __('Before') }}</p><pre class="overflow-x-auto whitespace-pre-wrap break-all text-xs">{{ json_encode($entry->old_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></div>
                            <div><p class="font-medium">{{ __('After') }}</p><pre class="overflow-x-auto whitespace-pre-wrap break-all text-xs">{{ json_encode($entry->new_values, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre></div>
                        </div>
                    </details>
                @empty
                    <p>{{ __('No audit entries for this user.') }}</p>
                @endforelse
            </div>
            <div class="mt-4">{{ $entries->links() }}</div>
        </x-ui.card>

</x-ui.record-panel>
@if (isset($recordSections['maintenance']))
<x-ui.record-panel name="maintenance">
<x-ui.card :title="__('Record maintenance')">            @if (! $managedUser->trashed() && $managedUser->id !== auth('tenant')->id())
                <div class="mt-4 flex flex-wrap gap-3">
                    <form method="POST" action="{{ route('tenant.users.status', $managedUser) }}" data-confirm="{{ $managedUser->is_active ? __('Suspend this user and revoke their sessions?') : __('Activate this user? Existing database grants will become usable for active databases.') }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="is_active" value="{{ $managedUser->is_active ? '0' : '1' }}">
                        <x-ui.button type="submit" variant="secondary">{{ $managedUser->is_active ? __('Suspend user') : __('Activate user') }}</x-ui.button>
                    </form>
                    <form method="POST" action="{{ route('tenant.users.destroy', $managedUser) }}" data-confirm="{{ __('Delete this user and revoke all their grants? Their audit history will be preserved.') }}">
                        @csrf @method('DELETE')
                        <x-ui.button type="submit" variant="danger">{{ __('Delete user') }}</x-ui.button>
                    </form>
                </div>
            @endif
</x-ui.card>
</x-ui.record-panel>
@endif
</x-ui.record-tabs>
    </div>
@endsection
