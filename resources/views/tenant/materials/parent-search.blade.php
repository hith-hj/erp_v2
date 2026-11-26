<form method="GET" class="ui-toolbar mb-2 rounded-xl bg-white ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800">
    @if (request()->routeIs('tenant.materials.show'))<input type="hidden" name="tab" value="edit">@endif
    @if (request()->routeIs('tenant.materials.create') && request('view') === 'tree')<input type="hidden" name="view" value="tree">@endif
    @if (request()->routeIs('tenant.materials.create') && $selectedParent)<input type="hidden" name="parent_id" value="{{ $selectedParent->id }}">@endif
    <div class="ui-toolbar-search"><x-ui.input type="search" name="parent_search" :aria-label="__('Find parent materials')" :placeholder="__('Find parent materials')" :value="request('parent_search')" /></div>
    <x-ui.help :text="__('Choose parent search results before entering edits. Up to 50 matching parents are shown.')" />
    <x-ui.button type="submit" variant="secondary" icon="search">{{ __('Search') }}</x-ui.button>
</form>
