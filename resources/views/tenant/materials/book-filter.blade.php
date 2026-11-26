@if ($materialBooks->isNotEmpty())
    <div class="ui-toolbar-filter max-w-full sm:max-w-64">
        <label for="book_id" class="text-xs text-slate-600 dark:text-slate-400">{{ __('Material book') }}</label>
        <x-ui.select name="book_id" :options="$materialBooks" :value="request('book_id')" :placeholder="__('All')" />
    </div>
@endif
