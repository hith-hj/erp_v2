<form method="GET" class="mb-5 flex flex-wrap items-end gap-3 rounded-xl bg-white p-4 ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800">
    @if (isset($material) && $material)<input type="hidden" name="tab" value="edit">@endif
    <div class="min-w-48 flex-1"><x-ui.input name="parent_search" :label="__('Find parent materials')" :value="request('parent_search')" :hint="__('Choose parent search results before entering edits. Up to 50 matching parents are shown.')" /></div>
    <x-ui.button type="submit" variant="secondary" icon="search">{{ __('Search') }}</x-ui.button>
</form>
