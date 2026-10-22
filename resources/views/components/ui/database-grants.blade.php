@props(['sources', 'users', 'activeUserCount', 'creator' => false, 'prefix' => 'new'])
<div x-data="{ mode: @js(old('grant_mode', $creator ? 'creator' : 'all')), search: '', selected: @js(old('grant_users', [])) }" class="space-y-3">
    <x-ui.select name="grant_mode" :id="$prefix.'-grant-mode'" x-model="mode" :label="__('Access recipients')"
        :options="($creator ? ['creator' => __('Creator only')] : []) + ['selected' => __('Selected active users'), 'all' => __('All active users'), 'copy' => __('Copy access from a database')]" />
    <p x-show="mode === 'all'" class="text-sm text-slate-600 dark:text-slate-300">{{ __(':count active users will receive access.', ['count' => $activeUserCount]) }}</p>
    <div x-show="mode === 'copy'" x-cloak>
        <x-ui.select name="grant_source" :id="$prefix.'-grant-source'" x-bind:disabled="mode !== 'copy'" :label="__('Copy access from a database')" :placeholder="__('Select a database')" :options="$sources->mapWithKeys(fn ($source) => [$source->id => $source->name.' ('.__(':count active users', ['count' => $source->active_grant_count ?? 0]).')'])->all()" />
        <p class="mt-2 text-sm">{{ __('Only currently active users are copied. Future access changes are independent.') }}</p>
    </div>
    <div x-show="mode === 'selected'" x-cloak class="space-y-2">
        <x-ui.input :id="$prefix.'-user-search'" x-model="search" :label="__('Search name or email')" />
        <p class="text-sm" x-text="@js(__('Selected users')) + ': ' + selected.length"></p>
        <div class="max-h-64 space-y-2 overflow-y-auto rounded-lg border border-slate-200 p-3 dark:border-slate-700">
            @foreach ($users as $candidate)
                <label class="flex items-center gap-2" x-show="@js(mb_strtolower($candidate->name.' '.$candidate->email)).includes(search.toLowerCase())">
                    <input type="checkbox" name="grant_users[]" value="{{ $candidate->id }}" x-model="selected" x-bind:disabled="mode !== 'selected'" class="rounded">
                    <span>{{ $candidate->name }} <span class="text-sm text-slate-500">{{ $candidate->email }}</span></span>
                </label>
            @endforeach
        </div>
    </div>
    @error('grant_users') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
    @if ($creator)<p class="text-sm text-slate-600 dark:text-slate-300">{{ __('The creator always receives access.') }}</p>@endif
</div>
