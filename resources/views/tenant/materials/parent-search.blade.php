<form method="GET" class="mb-5 flex flex-wrap items-end gap-3 rounded-xl bg-white p-4 ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800">
    @if (request()->routeIs('tenant.materials.show'))<input type="hidden" name="tab" value="edit">@endif
    @if (request()->routeIs('tenant.materials.create') && request('view') === 'tree')<input type="hidden" name="view" value="tree">@endif
    @if (request()->routeIs('tenant.materials.create') && $selectedParent)<input type="hidden" name="parent_id" value="{{ $selectedParent->id }}">@endif
    <div class="min-w-48 flex-1"><x-ui.input name="parent_search" :label="__('Find parent materials')" :value="request('parent_search')" :hint="__('Choose parent search results before entering edits. Up to 50 matching parents are shown.')" /></div>
    <x-ui.button type="submit" variant="secondary" icon="search">{{ __('Search') }}</x-ui.button>
</form>
